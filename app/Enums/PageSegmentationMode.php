<?php

namespace App\Enums;

/**
 * Tesseract page layouts, backed by the value passed to `--psm`.
 */
enum PageSegmentationMode: int
{
    /** Detects the layout automatically, including multiple columns. */
    case Automatic = 3;

    /** Assumes a single column of text of variable sizes. */
    case SingleColumn = 4;

    /** Assumes a single uniform block of text. */
    case SingleBlock = 6;
}
