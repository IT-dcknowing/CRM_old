<?php

namespace App\Http\Portal;

use ZipArchive;

/**
 * Verifie que le contenu d'une piece jointe correspond au type annonce
 * (guide d'integration, 4.2 : « TaskFlow verifie le contenu reel »).
 *
 * La verification repose sur la signature des fichiers plutot que sur
 * finfo, dont le resultat varie selon la version de libmagic installee
 * (un .docx y apparait souvent comme application/zip) :
 * - PDF : %PDF- ; JPEG : FF D8 FF ; PNG : 89 50 4E 47 0D 0A 1A 0A ;
 * - DOCX / XLSX : archive ZIP contenant word/document.xml ou xl/workbook.xml.
 */
class PortalAttachmentInspector
{

    const DOCX = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';
    const XLSX = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    const ALLOWED = ['application/pdf', 'image/jpeg', 'image/png', self::DOCX, self::XLSX];

    public function matches(string $content, string $mimeType): bool
    {
        return match ($mimeType) {
            'application/pdf' => str_starts_with($content, '%PDF-'),
            'image/jpeg' => str_starts_with($content, "\xFF\xD8\xFF"),
            'image/png' => str_starts_with($content, "\x89PNG\r\n\x1A\n"),
            self::DOCX => $this->zipContains($content, 'word/document.xml'),
            self::XLSX => $this->zipContains($content, 'xl/workbook.xml'),
            default => false,
        };
    }

    private function zipContains(string $content, string $entry): bool
    {
        if (!str_starts_with($content, "PK\x03\x04") || !class_exists(ZipArchive::class)) {
            return false;
        }

        $fichier = tempnam(sys_get_temp_dir(), 'tkzip');

        try {
            file_put_contents($fichier, $content);

            $zip = new ZipArchive();

            if ($zip->open($fichier, ZipArchive::RDONLY) !== true) {
                return false;
            }

            $present = $zip->locateName($entry) !== false;
            $zip->close();

            return $present;
        } finally {
            @unlink($fichier);
        }
    }

}
