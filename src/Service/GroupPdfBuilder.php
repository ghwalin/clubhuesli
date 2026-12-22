<?php

declare(strict_types=1);

namespace Clubhuesli\Service;

use Clubhuesli\Pdf\SimplePdf;

/**
 * Lays out the PDF documents of a group: the member list and the data sheets of players.
 *
 * The builder only knows plain data; collecting it (and checking who may see it) is the job of the controller.
 */
final class GroupPdfBuilder
{
    /** Left and right margin in mm. */
    private const MARGIN = 12.0;

    /** Distance of the table text from the cell border in mm. */
    private const PADDING = 1.5;

    /** Font size of the table in points. */
    private const FONT = 9.0;

    /** Line height of the table in mm. */
    private const LEADING = 4.2;

    /**
     * Builds the member list as a PDF in landscape format.
     *
     * @param string                                                                                                  $groupName Name of the group.
     * @param string                                                                                                  $season    Name of the season.
     * @param string                                                                                                  $created   Date of creation (shown in the footer).
     * @param array<int, array{role: string, name: string, address: string, email: string, phone: string}> $members   The rows.
     *
     * @return string The bytes of the PDF.
     */
    public function memberList(string $groupName, string $season, string $created, array $members): string
    {
        $pdf     = new SimplePdf();
        $columns = [
            ['title' => 'Rolle / Funktion', 'key' => 'role', 'width' => 42.0],
            ['title' => 'Name', 'key' => 'name', 'width' => 48.0],
            ['title' => 'Adresse, PLZ Ort', 'key' => 'address', 'width' => 62.0],
            ['title' => 'E-Mail', 'key' => 'email', 'width' => 68.0],
            ['title' => 'Telefon', 'key' => 'phone', 'width' => 45.0],
        ];
        $left   = self::MARGIN;
        $right  = 297.0 - self::MARGIN;
        $bottom = 210.0 - 14.0;

        $startPage = function () use ($pdf, $groupName, $season, $columns, $left, $right): float {
            $pdf->addPage(true);
            $pdf->text($left, 16, 'Mitgliederliste ' . $groupName, 15, true);
            $pdf->text($left, 22, 'Saison ' . $season, 9, false, 0.35);
            $y = 28.0;
            $x = $left;
            foreach ($columns as $column) {
                $pdf->text($x + self::PADDING, $y + 3.6, $column['title'], self::FONT, true);
                $x += $column['width'];
            }
            $pdf->line($left, $y + 5.5, $right, $y + 5.5, 0.8);

            return $y + 5.5;
        };

        $y = $startPage();
        foreach ($members as $member) {
            $cells  = [];
            $height = 1;
            $x      = $left;
            foreach ($columns as $column) {
                $lines  = $pdf->wrap((string) $member[$column['key']], $column['width'] - 2 * self::PADDING, self::FONT);
                $cells[] = [$x, $lines];
                $height = max($height, count($lines));
                $x     += $column['width'];
            }
            $rowHeight = $height * self::LEADING + 2.4;
            if ($y + $rowHeight > $bottom) {
                $y = $startPage();
            }
            foreach ($cells as [$cellX, $lines]) {
                foreach ($lines as $index => $line) {
                    $pdf->text($cellX + self::PADDING, $y + 3.8 + $index * self::LEADING, $line, self::FONT);
                }
            }
            $y += $rowHeight;
            $pdf->line($left, $y, $right, $y, 0.3, 0.75);
        }
        if ($members === []) {
            $pdf->text($left + self::PADDING, $y + 6, 'Keine Mitglieder in dieser Saison.', self::FONT, false, 0.35);
        }

        $this->footers($pdf, $created, 297.0, 210.0);

        return $pdf->output('Mitgliederliste ' . $groupName);
    }

    /**
     * Builds the data sheets, one portrait page per player.
     *
     * @param string                                                                          $groupName Name of the team.
     * @param string                                                                          $season    Name of the season.
     * @param string                                                                          $created   Date of creation (shown in the footer).
     * @param array<int, array<string, mixed>>                                                $players   One entry per player with the keys name, street, city,
     *                                                                                                   birthDate, phone, email, jsNumber, licenseNumber,
     *                                                                                                   photoConsent (null: line left out) and guardians (list of
     *                                                                                                   name, street, city, email, phone; minors only).
     *
     * @return string The bytes of the PDF.
     */
    public function dataSheets(string $groupName, string $season, string $created, array $players): string
    {
        $pdf    = new SimplePdf();
        $fields = [
            'street'        => 'Adresse',
            'city'          => 'PLZ, Ort',
            'birthDate'     => 'Geburtsdatum',
            'phone'         => 'Telefonnummer',
            'email'         => 'E-Mail-Adresse',
            'jsNumber'      => 'J+S-Nummer',
            'licenseNumber' => 'Lizenznummer',
            'photoConsent'  => 'Einverständnis Foto',
        ];
        $left  = 20.0;
        $right = 190.0;
        foreach ($players as $player) {
            $pdf->addPage();
            $pdf->text($left, 24, 'Datenblatt', 11, false, 0.35);
            $pdf->text($left, 34, (string) $player['name'], 20, true);
            $pdf->text($left, 41, $groupName . ' · Saison ' . $season, 10, false, 0.35);
            $pdf->line($left, 46, $right, 46, 1.0);

            $y = 58.0;
            foreach ($fields as $key => $label) {
                if ($key === 'photoConsent' && ($player[$key] ?? null) === null) {
                    continue;
                }
                $pdf->text($left, $y, $label, 9, false, 0.4);
                $lines = $pdf->wrap((string) ($player[$key] ?? ''), $right - $left - 55, 12);
                foreach ($lines as $index => $line) {
                    $pdf->text($left + 55, $y + $index * 5.5, $line, 12);
                }
                $y += max(1, count($lines)) * 5.5 + 7;
                $pdf->line($left, $y - 7.5, $right, $y - 7.5, 0.3, 0.8);
            }

            $guardians = $player['guardians'] ?? [];
            if ($guardians !== []) {
                $y += 4;
                $pdf->text($left, $y, count($guardians) === 1 ? 'Erziehungsberechtigte/r' : 'Erziehungsberechtigte', 12, true);
                $y += 3;
                $pdf->line($left, $y, $right, $y, 1.0);
                $y += 9;
                foreach ($guardians as $guardian) {
                    $pdf->text($left, $y, (string) $guardian['name'], 11, true);
                    $y += 6;
                    foreach (['street' => 'Adresse', 'city' => 'PLZ, Ort', 'phone' => 'Telefon', 'email' => 'E-Mail'] as $key => $label) {
                        if (($guardian[$key] ?? '') === '') {
                            continue;
                        }
                        $pdf->text($left, $y, $label, 9, false, 0.4);
                        foreach ($pdf->wrap((string) $guardian[$key], $right - $left - 55, 11) as $line) {
                            $pdf->text($left + 55, $y, $line, 11);
                            $y += 5.2;
                        }
                        $y += 1.3;
                    }
                    $y += 5;
                }
            }
        }
        if ($players === []) {
            $pdf->addPage();
            $pdf->text($left, 30, 'Keine Spielerinnen in dieser Saison.', 12);
        }

        $this->footers($pdf, $created, 210.0, 297.0);

        return $pdf->output('Datenblätter ' . $groupName);
    }

    /**
     * Adds creation date and page numbers to every page.
     *
     * @param SimplePdf $pdf     The document.
     * @param string    $created Date of creation.
     * @param float     $width   Page width in mm.
     * @param float     $height  Page height in mm.
     */
    private function footers(SimplePdf $pdf, string $created, float $width, float $height): void
    {
        $total = $pdf->pageCount();
        for ($page = 0; $page < $total; $page++) {
            $pdf->setPage($page);
            $pdf->text(self::MARGIN, $height - 8, 'Erstellt am ' . $created, 8, false, 0.4);
            $label = 'Seite ' . ($page + 1) . ' von ' . $total;
            $pdf->text($width - self::MARGIN - $pdf->width($label, 8), $height - 8, $label, 8, false, 0.4);
        }
    }
}
