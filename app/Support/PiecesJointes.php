<?php

namespace App\Support;

use App\Models\Attachment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Photos jointes (cahier M2, M5, M6). Disque PRIVÉ (`storage/app/private`), jamais dans `public/` ; servies par un
 * contrôleur qui vérifie l'accès. Formats d'un téléphone, iPhone compris (HEIC) : le navigateur convertit d'abord
 * le HEIC en JPEG (heic2any) ; s'il n'a pas pu, le fichier HEIC est gardé tel quel et se télécharge
 * (leçon Nethairu : jamais la règle `image`, qui refuse le HEIC).
 */
final class PiecesJointes
{
    public const TAILLE_MAX_KO = 10_240;

    /** @return list<string> */
    public static function regles(): array
    {
        return ['file', 'mimes:jpg,jpeg,png,webp,heic,heif', 'max:'.self::TAILLE_MAX_KO];
    }

    public static function enregistrer(UploadedFile $fichier, Model $sujet): Attachment
    {
        $extension = strtolower($fichier->extension() ?: $fichier->getClientOriginalExtension() ?: 'bin');

        $piece = new Attachment;
        $piece->forceFill([
            'attachable_type' => $sujet->getMorphClass(),
            'attachable_id' => $sujet->getKey(),
            'original_name' => Str::limit(basename((string) $fichier->getClientOriginalName()), 180, '') ?: 'photo.'.$extension,
            'mime' => (string) $fichier->getMimeType(),
            'size' => (int) $fichier->getSize(),
            'path' => '',
        ])->save();

        $chemin = $fichier->storeAs('pieces-jointes/'.$sujet->getMorphClass(), $piece->ref.'.'.$extension, 'local');
        $piece->forceFill(['path' => $chemin])->save();

        return $piece;
    }

    public static function reponse(Attachment $piece): StreamedResponse
    {
        $disque = Storage::disk('local');
        abort_unless($piece->path !== '' && $disque->exists($piece->path), 404);

        return $disque->response($piece->path, $piece->ref.'.'.pathinfo($piece->path, PATHINFO_EXTENSION), [
            'Content-Type' => $piece->mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
            'Content-Security-Policy' => "default-src 'none'",
        ], $piece->estAffichable() ? 'inline' : 'attachment');
    }
}
