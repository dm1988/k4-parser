//! Spike: OCR selected pages of a PDF in a single process.
//!
//! The PDF is opened once with poppler-glib (the library behind `pdftoppm`) and
//! pages are rendered at 200 DPI on the main thread, because poppler documents
//! are not `Send`. Grayscale frames stream over a bounded channel to N worker
//! threads, each owning one libtesseract instance (model loaded once per worker),
//! so rendering and OCR overlap.
//!
//! Usage: flight-plan-ocr <pdf> <page-index,page-index,...> [--workers N]
//! Prints `{"<page index>": "<text>", ...}` to stdout and timings to stderr.
//!
//! Build and run (from this directory, inside the Colima/Docker VM):
//!   docker build -t k4-flight-plan-ocr-spike:dev .
//!   docker run --rm -v "$PWD:/src" -v k4-ocr-spike-cargo:/usr/local/cargo/registry \
//!     -v k4-ocr-spike-target:/target -e CARGO_TARGET_DIR=/target \
//!     k4-flight-plan-ocr-spike:dev cargo build --release
//!   docker run --rm -e OMP_THREAD_LIMIT=1 -v k4-ocr-spike-target:/target -v <pdf dir>:/pdfs:ro \
//!     k4-flight-plan-ocr-spike:dev /target/release/flight-plan-ocr /pdfs/<file>.pdf 84,85,86 --workers 2

use std::collections::BTreeMap;
use std::process::ExitCode;
use std::sync::mpsc::{Receiver, SyncSender, sync_channel};
use std::sync::{Arc, Mutex};
use std::thread;
use std::time::Instant;

use tesseract::Tesseract;

const DPI: f64 = 200.0;
const PAGE_SEGMENTATION_MODE: &str = "6";

struct Frame {
    page_index: i32,
    width: i32,
    height: i32,
    gray: Vec<u8>,
}

struct Recognized {
    page_index: i32,
    text: String,
    millis: u128,
}

fn main() -> ExitCode {
    match run() {
        Ok(()) => ExitCode::SUCCESS,
        Err(message) => {
            eprintln!("error: {message}");
            ExitCode::FAILURE
        }
    }
}

fn run() -> Result<(), String> {
    let started = Instant::now();
    let (pdf_path, page_indexes, workers) = parse_arguments()?;

    let (frame_sender, frame_receiver) = sync_channel::<Frame>(workers * 2);
    let frame_receiver = Arc::new(Mutex::new(frame_receiver));
    let (result_sender, result_receiver) = sync_channel::<Result<Recognized, String>>(page_indexes.len());

    let handles: Vec<_> = (0..workers)
        .map(|_| {
            let frames = Arc::clone(&frame_receiver);
            let results = result_sender.clone();
            thread::spawn(move || ocr_worker(&frames, &results))
        })
        .collect();
    drop(result_sender);

    render_pages(&pdf_path, &page_indexes, &frame_sender)?;
    drop(frame_sender);

    let mut texts = BTreeMap::new();
    for result in result_receiver {
        let recognized = result?;
        eprintln!("ocr    page_index={} {}ms", recognized.page_index, recognized.millis);
        texts.insert(recognized.page_index.to_string(), recognized.text.trim().to_string());
    }
    for handle in handles {
        handle.join().map_err(|_| "OCR worker panicked".to_string())?;
    }

    let json = serde_json::to_string(&texts).map_err(|error| error.to_string())?;
    println!("{json}");
    eprintln!("total  {}ms  pages={} workers={workers}", started.elapsed().as_millis(), texts.len());

    Ok(())
}

fn parse_arguments() -> Result<(String, Vec<i32>, usize), String> {
    let arguments: Vec<String> = std::env::args().skip(1).collect();
    let usage = "usage: flight-plan-ocr <pdf> <page-index,...> [--workers N]";
    let pdf_path = arguments.first().ok_or(usage)?.clone();
    let page_indexes = arguments
        .get(1)
        .ok_or(usage)?
        .split(',')
        .map(|index| index.trim().parse::<i32>().map_err(|_| format!("invalid page index: {index}")))
        .collect::<Result<Vec<_>, _>>()?;
    let workers = match arguments.iter().position(|argument| argument == "--workers") {
        Some(position) => arguments
            .get(position + 1)
            .and_then(|value| value.parse::<usize>().ok())
            .filter(|&value| value > 0)
            .ok_or("--workers expects a positive integer")?,
        None => thread::available_parallelism().map_or(1, |count| count.get()),
    };

    Ok((pdf_path, page_indexes, workers))
}

fn render_pages(pdf_path: &str, page_indexes: &[i32], frames: &SyncSender<Frame>) -> Result<(), String> {
    let opened = Instant::now();
    let absolute_path = std::fs::canonicalize(pdf_path).map_err(|error| format!("{pdf_path}: {error}"))?;
    let uri = format!("file://{}", absolute_path.display());
    let document = poppler::Document::from_file(&uri, None).map_err(|error| error.to_string())?;
    eprintln!("open   {}ms  pages={}", opened.elapsed().as_millis(), document.n_pages());

    for &page_index in page_indexes {
        let rendered = Instant::now();
        let page = document
            .page(page_index)
            .ok_or_else(|| format!("page index {page_index} is out of range"))?;
        let frame = render_page(&page, page_index)?;
        eprintln!("render page_index={page_index} {}ms", rendered.elapsed().as_millis());
        frames.send(frame).map_err(|_| "OCR workers stopped early".to_string())?;
    }

    Ok(())
}

fn render_page(page: &poppler::Page, page_index: i32) -> Result<Frame, String> {
    let scale = DPI / 72.0;
    let (width_points, height_points) = page.size();
    let width = (width_points * scale).ceil() as i32;
    let height = (height_points * scale).ceil() as i32;

    let mut surface =
        cairo::ImageSurface::create(cairo::Format::Rgb24, width, height).map_err(|error| error.to_string())?;
    {
        let context = cairo::Context::new(&surface).map_err(|error| error.to_string())?;
        context.set_source_rgb(1.0, 1.0, 1.0);
        context.paint().map_err(|error| error.to_string())?;
        context.scale(scale, scale);
        page.render(&context);
    }
    surface.flush();

    let stride = surface.stride() as usize;
    let data = surface.data().map_err(|error| error.to_string())?;
    let mut gray = Vec::with_capacity((width * height) as usize);
    for row in data.chunks_exact(stride).take(height as usize) {
        // Rgb24 is native-endian xRGB: B, G, R, x on little-endian hosts.
        for pixel in row[..width as usize * 4].chunks_exact(4) {
            let luminance = (u32::from(pixel[2]) * 77 + u32::from(pixel[1]) * 151 + u32::from(pixel[0]) * 28) >> 8;
            gray.push(luminance as u8);
        }
    }

    Ok(Frame { page_index, width, height, gray })
}

fn ocr_worker(frames: &Mutex<Receiver<Frame>>, results: &SyncSender<Result<Recognized, String>>) {
    let mut tesseract = match new_tesseract() {
        Ok(tesseract) => Some(tesseract),
        Err(error) => {
            let _ = results.send(Err(error));
            return;
        }
    };

    loop {
        let Ok(frame) = frames.lock().map_err(|_| ()).and_then(|receiver| receiver.recv().map_err(|_| ())) else {
            return;
        };
        let Some(engine) = tesseract.take() else {
            return;
        };

        match recognize(engine, &frame) {
            Ok((engine, recognized)) => {
                tesseract = Some(engine);
                if results.send(Ok(recognized)).is_err() {
                    return;
                }
            }
            Err(error) => {
                let _ = results.send(Err(error));
                return;
            }
        }
    }
}

fn new_tesseract() -> Result<Tesseract, String> {
    Tesseract::new(None, Some("eng"))
        .map_err(|error| error.to_string())?
        .set_variable("tessedit_pageseg_mode", PAGE_SEGMENTATION_MODE)
        .map_err(|error| error.to_string())
}

fn recognize(engine: Tesseract, frame: &Frame) -> Result<(Tesseract, Recognized), String> {
    let started = Instant::now();
    let mut engine = engine
        .set_frame(&frame.gray, frame.width, frame.height, 1, frame.width)
        .map_err(|error| format!("page index {}: {error}", frame.page_index))?
        .set_source_resolution(DPI as i32)
        .recognize()
        .map_err(|error| format!("page index {}: {error}", frame.page_index))?;
    let text = engine
        .get_text()
        .map_err(|error| format!("page index {}: {error}", frame.page_index))?;

    Ok((
        engine,
        Recognized { page_index: frame.page_index, text, millis: started.elapsed().as_millis() },
    ))
}
