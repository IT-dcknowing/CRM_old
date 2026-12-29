<?php

namespace App\Services\Tickets;

use App\Helper\Files;
use App\Models\TicketFile;
use App\Models\TicketReply;
use Illuminate\Http\UploadedFile;

/**
 * Enregistre les pieces jointes d'un ticket, rattachees a une reponse comme
 * dans le module natif (ticket_files.ticket_reply_id).
 *
 * Le stockage passe par Files::uploadLocalOrS3, comme partout dans
 * l'application : meme disque, meme table file_storage, memes refus (fichiers
 * PHP, scripts, .htaccess, XML, fichiers vides).
 *
 * Les controles propres au portail (types autorises, tailles, contenu reel du
 * fichier) sont faits en amont, a la validation de la requete.
 */
class TicketAttachmentStore
{

    /** Fichier recu depuis un formulaire de TaskFlow. */
    public function storeUploaded(TicketReply $reply, UploadedFile $file, int $userId, bool $visibleToClient): TicketFile
    {
        $hashname = Files::uploadLocalOrS3($file, TicketFile::FILE_PATH . '/' . $reply->id);

        return $this->record($reply, $userId, $file->getClientOriginalName(), $hashname, $file->getSize(), $visibleToClient);
    }

    /** Fichier recu en contenu brut (piece jointe base64 du portail, deja decodee). */
    public function storeContent(TicketReply $reply, string $filename, string $content, string $mimeType, int $userId, bool $visibleToClient): TicketFile
    {
        $temporaire = tempnam(sys_get_temp_dir(), 'tck');

        try {
            file_put_contents($temporaire, $content);

            // test = true : le fichier ne vient pas d'un envoi HTTP multipart,
            // is_uploaded_file() le refuserait sinon.
            $file = new UploadedFile($temporaire, $this->cleanFilename($filename), $mimeType, null, true);

            return $this->storeUploaded($reply, $file, $userId, $visibleToClient);
        } finally {
            @unlink($temporaire);
        }
    }

    private function record(TicketReply $reply, int $userId, string $filename, string $hashname, int $size, bool $visibleToClient): TicketFile
    {
        $ticketFile = new TicketFile();
        $ticketFile->user_id = $userId;
        $ticketFile->ticket_reply_id = $reply->id;
        $ticketFile->filename = $this->cleanFilename($filename);
        $ticketFile->hashname = $hashname;
        $ticketFile->size = $size;
        $ticketFile->visible_to_client = $visibleToClient;
        $ticketFile->save();

        return $ticketFile;
    }

    /** Nom affichable sans chemin ni caractere de controle, 150 caracteres au plus. */
    private function cleanFilename(string $filename): string
    {
        $nom = basename(str_replace('\\', '/', $filename));
        $nom = preg_replace('/[\x00-\x1F\x7F]+/u', '', $nom);

        return mb_substr(trim($nom) ?: 'fichier', 0, 150);
    }

}
