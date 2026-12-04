# flight-plan-ocr (Rust spike)

**Status: experiment only, not wired into the app.** Nothing in Laravel calls this binary,
and it isn't built by the Sail Dockerfile.

The spike tested whether moving OCR for image-only flight plan PDF pages
(`App\Services\FlightPlan\Extractor\PdfImagePageTextExtractor`) out of PHP and into a Rust process
would fix the 10–20s extraction bottleneck.

**Conclusion:** most of the cost wasn't PHP. It was redundant and inefficient work around
`pdftoppm` and `tesseract`, which was fixed in PHP. Rust is still ~3s faster on a release
whose pages haven't been OCRed yet, but slower on repeat pages unless it also gets a cache.
That isn't enough to justify a second language in the stack yet.

## What the spike does

`src/main.rs` opens the PDF once with poppler-glib (the library behind `pdftoppm`) and renders
each requested page at 200 DPI to an in-memory grayscale buffer. It streams those frames to N
worker threads, each holding its own libtesseract instance with the model loaded once.
Rendering and OCR overlap.

```
flight-plan-ocr <pdf> <page-index,page-index,...> [--workers N]
→ stdout: {"<page index>": "<text>", ...}    stderr: per-page timings
```

It does **not** cache results, correct upside-down pages, or handle errors the way production
needs.

## Measurements

Environment: Colima VM on a 2015 dual-core i7 (2 vCPUs, QEMU), Tesseract 5.3.4, Poppler on
Ubuntu 24.04. The workload is 11 image-only pages (Hong Kong AIC attachments) from
`CKS024231RJAA.pdf` and `CKS020426RKSI.pdf`. These pages are byte-identical across releases.

| Pipeline | Page not OCRed before | Page already OCRed from another release |
|---|---|---|
| Original PHP (one `pdftoppm` + one `tesseract` per page, sequential) | ~47s | ~47s (no reuse) |
| Optimized PHP (batched render, parallel OCR, per-page cache) | 13.0s | 1.8s |
| Rust spike, 2 workers | 9.8s | 9.9s (no cache) |
| Rust spike, 1 worker | 13.3s | — |

Optimized PHP on **1 vCPU** (`docker run --cpus=1`, including the upside-down retry):
`OCR_MAX_PROCESSES=1` took 23.3s and `=2` took 22.7s. That's within noise, so use 1 on a
single-core host.

### Where the original time went

| Cost | Share | Fix (all in PHP) |
|---|---|---|
| Re-OCRing identical attachments in every release | everything on a repeat | Cache OCR text by SHA-256 of the rendered page image |
| `pdftoppm -png` compressing ~11 MB of RGB per page | 7.7s → 1.6s for 11 pages | Render uncompressed grayscale PGM (`-gray`) |
| Scratch files on the sshfs bind mount (`storage/app`) | ~9s | Use the system temp directory |
| One `pdftoppm` process per page (re-parsing a 100+ page PDF each time) | part of render time | One call per contiguous page run |
| Sequential OCR | ~1.5–2× on 2 cores | Run up to `OCR_MAX_PROCESSES` at once |

Tesseract inference itself is the irreducible floor, ~0.6–2s per dense page on this hardware.
Rust can't make it faster, because it links the same libtesseract.

### What Rust still buys

- **Rendering in memory**: poppler-glib renders a page in 50–400ms with no file I/O. PHP's
  `pdftoppm` path takes ~150ms per page plus the PGM write and read.
- **Model loaded once per worker**: no per-page process spawn and `eng.traineddata` load.
- **Render/OCR overlap**: PHP renders everything first, then OCRs.

Together that's about 3s on 11 pages at 2 vCPUs. On a 1 vCPU host the gap should be smaller,
because OCR dominates and can't be parallelized.

### Output parity

On readable pages, Rust and PHP text match at 0.94–1.00 word-sequence similarity. The
differences come from cairo vs Splash rasterization and Rust's own RGB→gray conversion.

Two pages scored 0.38 and 0.63. Both are scanned upside down, so both pipelines produced
gibberish. That led to the upside-down retry now in the PHP extractor: Tesseract's mean word
confidence is ~89–95 on upright pages and ~30–38 on upside-down ones, so low-confidence pages
are re-OCRed after a 180° flip. Running Tesseract's orientation detection (`--psm 0`) on every
page was rejected because it costs 2.5–4s per page. 90°/270° rotations are not handled; none
were observed.

## Cost of adopting it

- A Rust toolchain stage in `docker/8.4/Dockerfile`, plus `libpoppler-glib-dev`,
  `libtesseract-dev`, `libleptonica-dev` and `clang` at build time (bindgen).
- A process/JSON contract between PHP and the binary, with error mapping to
  `FlightRouteNotFoundException` and its logging.
- Moving or duplicating the per-page cache and the upside-down retry.
- A second language for maintainers, with Rust/Cargo CI and dependency updates.

## When to revisit

- Production gets more cores and per-release OCR on new attachments still matters. The
  in-process render/OCR overlap scales better than spawned processes.
- New releases routinely carry many *unique* image pages, so the cache rarely hits.
- Memory becomes a constraint. One process with N engines uses less than N `tesseract`
  processes.

## Build and run

Run these from this directory against the Colima/Docker VM. The image matches the Sail base
(Ubuntu 24.04), so library versions line up.

```sh
docker build -t k4-flight-plan-ocr-spike:dev .
docker run --rm -v "$PWD:/src" -v k4-ocr-spike-cargo:/usr/local/cargo/registry \
  -v k4-ocr-spike-target:/target -e CARGO_TARGET_DIR=/target \
  k4-flight-plan-ocr-spike:dev cargo build --release
docker run --rm -e OMP_THREAD_LIMIT=1 -v k4-ocr-spike-target:/target \
  -v "$PWD/../../storage/app/private/flight_releases:/pdfs:ro" \
  k4-flight-plan-ocr-spike:dev \
  /target/release/flight-plan-ocr /pdfs/CKS024231RJAA.pdf 84,85,86 --workers 2
```

Clean up afterwards:
`docker rmi k4-flight-plan-ocr-spike:dev && docker volume rm k4-ocr-spike-cargo k4-ocr-spike-target`.
