<?php

declare(strict_types=1);

namespace Clubhuesli\Pdf;

/**
 * A very small PDF writer for text documents: A4 pages, the standard fonts Helvetica and
 * Helvetica-Bold (no font files needed), lines and word-wrapped text.
 *
 * Coordinates are in millimetres from the top left corner of the page. Text is UTF-8 and is
 * converted to Windows-1252, so German umlauts and French accents work; other characters
 * become «?».
 */
final class SimplePdf
{
    /** Points per millimetre. */
    private const MM = 72 / 25.4;

    /** Widths (1/1000 em) of Helvetica for the characters 32 to 126. */
    private const WIDTHS = [
        278, 278, 355, 556, 556, 889, 667, 191, 333, 333, 389, 584, 278, 333, 278, 278,
        556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 278, 278, 584, 584, 584, 556,
        1015, 667, 667, 722, 722, 667, 611, 778, 722, 278, 500, 667, 556, 833, 722, 778,
        667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 278, 278, 278, 469, 556,
        333, 556, 556, 500, 556, 556, 278, 556, 556, 222, 222, 500, 222, 833, 556, 556,
        556, 556, 333, 500, 278, 556, 500, 722, 500, 500, 500, 334, 260, 334, 584,
    ];

    /** Widths (1/1000 em) of Helvetica-Bold for the characters 32 to 126. */
    private const WIDTHS_BOLD = [
        278, 333, 474, 556, 556, 889, 722, 238, 333, 333, 389, 584, 278, 333, 278, 278,
        556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 333, 333, 584, 584, 584, 611,
        975, 722, 722, 722, 722, 667, 611, 778, 722, 278, 556, 722, 611, 833, 722, 778,
        667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 333, 278, 333, 584, 556,
        333, 556, 611, 556, 611, 556, 333, 611, 611, 278, 278, 556, 278, 889, 611, 611,
        611, 611, 389, 556, 333, 611, 556, 778, 556, 556, 500, 389, 280, 389, 584,
    ];

    /** @var array<int, string> Content stream of each page. */
    private array $pages = [];

    /** @var array<int, array{float, float}> Width and height of each page in millimetres. */
    private array $sizes = [];

    /** @var int Index of the page that is drawn on. */
    private int $current = -1;

    /**
     * Starts a new A4 page and makes it the current one.
     *
     * @param bool $landscape True for landscape format.
     *
     * @return int Index of the page (starting at 0).
     */
    public function addPage(bool $landscape = false): int
    {
        $this->pages[] = '';
        $this->sizes[] = $landscape ? [297.0, 210.0] : [210.0, 297.0];
        $this->current = count($this->pages) - 1;

        return $this->current;
    }

    /**
     * Makes an existing page the current one (for page numbers added at the end).
     *
     * @param int $index Index of the page.
     */
    public function setPage(int $index): void
    {
        $this->current = $index;
    }

    /**
     * Returns the number of pages.
     *
     * @return int The number of pages.
     */
    public function pageCount(): int
    {
        return count($this->pages);
    }

    /**
     * Returns the size of the current page.
     *
     * @return array{float, float} Width and height in millimetres.
     */
    public function pageSize(): array
    {
        return $this->sizes[$this->current];
    }

    /**
     * Draws one line of text.
     *
     * @param float  $x     Left edge in mm.
     * @param float  $y     Baseline in mm from the top.
     * @param string $text  The text (UTF-8); no line breaks.
     * @param float  $size  Font size in points.
     * @param bool   $bold  Whether to use the bold font.
     * @param float  $grey  Grey value from 0 (black) to 1 (white).
     */
    public function text(float $x, float $y, string $text, float $size = 10, bool $bold = false, float $grey = 0.0): void
    {
        $height = $this->sizes[$this->current][1];
        $this->pages[$this->current] .= sprintf(
            "BT %.3F g /%s %.2F Tf %.2F %.2F Td (%s) Tj ET\n",
            $grey,
            $bold ? 'F2' : 'F1',
            $size,
            $x * self::MM,
            ($height - $y) * self::MM,
            self::escape($text)
        );
    }

    /**
     * Draws a horizontal or any other straight line.
     *
     * @param float $x1    Start x in mm.
     * @param float $y1    Start y in mm.
     * @param float $x2    End x in mm.
     * @param float $y2    End y in mm.
     * @param float $width Line width in points.
     * @param float $grey  Grey value from 0 (black) to 1 (white).
     */
    public function line(float $x1, float $y1, float $x2, float $y2, float $width = 0.5, float $grey = 0.0): void
    {
        $height = $this->sizes[$this->current][1];
        $this->pages[$this->current] .= sprintf(
            "%.3F G %.2F w %.2F %.2F m %.2F %.2F l S\n",
            $grey,
            $width,
            $x1 * self::MM,
            ($height - $y1) * self::MM,
            $x2 * self::MM,
            ($height - $y2) * self::MM
        );
    }

    /**
     * Measures a text.
     *
     * @param string $text The text (UTF-8).
     * @param float  $size Font size in points.
     * @param bool   $bold Whether the bold font is used.
     *
     * @return float Width in millimetres.
     */
    public function width(string $text, float $size = 10, bool $bold = false): float
    {
        $table = $bold ? self::WIDTHS_BOLD : self::WIDTHS;
        $total = 0;
        foreach (str_split(self::encode($text)) as $character) {
            $code   = ord($character);
            $total += $table[$code - 32] ?? 556; // accented letters and other signs: average width
        }

        return $total / 1000 * $size / self::MM;
    }

    /**
     * Breaks a text into lines that fit a width; explicit line breaks are kept and long words are split.
     *
     * @param string $text     The text (UTF-8).
     * @param float  $maxWidth Available width in mm.
     * @param float  $size     Font size in points.
     * @param bool   $bold     Whether the bold font is used.
     *
     * @return array<int, string> The lines (at least one, possibly empty).
     */
    public function wrap(string $text, float $maxWidth, float $size = 10, bool $bold = false): array
    {
        $lines = [];
        foreach (preg_split('/\R/u', $text) ?: [''] as $paragraph) {
            $current = '';
            foreach (preg_split('/\s+/u', trim($paragraph), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
                while ($this->width($word, $size, $bold) > $maxWidth && mb_strlen($word) > 1) {
                    // A word wider than the cell is cut.
                    $cut = mb_strlen($word) - 1;
                    while ($cut > 1 && $this->width(mb_substr($word, 0, $cut), $size, $bold) > $maxWidth) {
                        $cut--;
                    }
                    if ($current !== '') {
                        $lines[] = $current;
                        $current = '';
                    }
                    $lines[]  = mb_substr($word, 0, $cut);
                    $word     = mb_substr($word, $cut);
                }
                $candidate = $current === '' ? $word : $current . ' ' . $word;
                if ($current !== '' && $this->width($candidate, $size, $bold) > $maxWidth) {
                    $lines[] = $current;
                    $current = $word;
                } else {
                    $current = $candidate;
                }
            }
            $lines[] = $current;
        }

        return $lines;
    }

    /**
     * Builds the PDF file.
     *
     * @param string $title Document title.
     *
     * @return string The bytes of the PDF.
     */
    public function output(string $title = ''): string
    {
        if ($this->pages === []) {
            $this->addPage();
        }
        $count   = count($this->pages);
        $objects = [];
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $kids = [];
        for ($i = 0; $i < $count; $i++) {
            $kids[] = (5 + $i * 2) . ' 0 R';
        }
        $objects[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . $count . ' >>';
        $objects[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objects[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
        foreach ($this->pages as $index => $content) {
            [$width, $height] = $this->sizes[$index];
            $pageId   = 5 + $index * 2;
            $stream   = function_exists('gzcompress') ? gzcompress($content, 6) : false;
            $filter   = $stream === false ? '' : ' /Filter /FlateDecode';
            $stream   = $stream === false ? $content : $stream;
            $objects[$pageId] = sprintf(
                '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents %d 0 R >>',
                $width * self::MM,
                $height * self::MM,
                $pageId + 1
            );
            $objects[$pageId + 1] = "<< /Length " . strlen($stream) . "{$filter} >>\nstream\n{$stream}\nendstream";
        }
        $infoId = 5 + $count * 2;
        $objects[$infoId] = '<< /Title (' . self::escape($title) . ') /Producer (Clubhuesli) >>';

        $pdf     = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($objects as $number => $body) {
            $offsets[$number] = strlen($pdf);
            $pdf .= "{$number} 0 obj\n{$body}\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= 'xref
0 ' . ($infoId + 1) . "\n0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }
        $pdf .= "trailer\n<< /Size " . ($infoId + 1) . " /Root 1 0 R /Info {$infoId} 0 R >>\nstartxref\n{$xref}\n%%EOF\n";

        return $pdf;
    }

    /**
     * Converts UTF-8 to the single-byte encoding of the PDF fonts.
     *
     * @param string $text The text (UTF-8).
     *
     * @return string The text in Windows-1252.
     */
    private static function encode(string $text): string
    {
        $text = str_replace(["\r", "\n", "\t"], ' ', $text);

        return mb_convert_encoding($text, 'Windows-1252', 'UTF-8');
    }

    /**
     * Escapes a text for a PDF string.
     *
     * @param string $text The text (UTF-8).
     *
     * @return string The encoded and escaped text.
     */
    private static function escape(string $text): string
    {
        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], self::encode($text));
    }
}
