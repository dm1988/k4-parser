# Project Guidelines

## Project Overview

K4 Extractor is a Laravel application for parsing crew roster and schedule documents, reviewing fleet activity, and exporting parsed events as iCalendar data.

The project is focused on automating the handling of crew scheduling and fleet activity information from documents into structured, reviewable data.

## Current Feature Focus

A current feature task is to add an airport info popover for each airport code in the flight route visualization.

### Goal
- Keep the flight route UI visually clean

### Design Direction
- The airport code remains the primary visual element

## Tech Stack

- Laravel
- PHP
- Tailwind CSS
- Vite
- MySQL/SQLite support
- Docker support via Laravel Sail

## Project Notes

- The app can run locally with SQLite or in Docker with MySQL and Redis.
- Frontend assets are built with Vite and Tailwind.
- OCR and document parsing are part of the core workflow.
- The project already includes export functionality for calendar-style event output.
- Documentation (Docs) only changes should not have their own repo branch.

## Working Rules

- Do not start code changes unless Sail is available. Request elevated access to Sail if needed. Documentation-only changes are the only exemption.
- When working from `TODO.md`, work on one `##` task at a time.
- Preserve unrelated working-tree changes.
- At the final integration checkpoint:
    1. Run only focused tests.
    2. Run Pint if PHP files changed.
    3. Run Larastan once, not after every small edit: `vendor/bin/sail bin phpstan analyse --memory-limit=1G`.
    4. Write a commit message for each `##` task.
    5. Update `TODO.md` with outcomes instead of adding another plan or duplicate checklist.

## Working Notes

- Keep UI interactions subtle and intentional.
- Preserve the existing brand palette and visual language where possible.
- Prioritize clarity and minimal clutter in the route visualization.
- Use small, lightweight affordances for discoverability rather than heavy visual decoration.

## Color Palette

- #1B365D — Primary: main brand color for headers, backgrounds, and primary buttons
- #C5A059 — Accent: used for call-to-action buttons, highlights, and icons
- #F8F9FA — Neutral: used for light background space and supporting surfaces
- #0B0E14 — Depth: used for high-contrast text, footers, and strong borders
- #4A5568 — Tertiary: used for secondary text, sub-headlines, and subtle dividers
