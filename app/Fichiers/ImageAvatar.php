<?php

declare(strict_types=1);

namespace App\Fichiers;

use GdImage;

/**
 * Validation stricte et ré-encodage d'une image envoyée par un utilisateur.
 *
 * Le contenu est décodé puis ré-encodé par GD : les métadonnées (EXIF, GPS, commentaires) et tout contenu
 * actif ajouté après les données d'image (polyglotte JPEG + PHP) disparaissent. Formats acceptés : JPEG, PNG, WebP
 * (jamais SVG ni GIF), reconnus sur le contenu et non sur le nom ou le type annoncé par le client.
 */
final class ImageAvatar
{
    public const TAILLE_MAX_OCTETS = 5 * 1024 * 1024;

    public const COTE_MIN = 64;

    public const COTE_MAX = 4000;

    public const TAILLE_AVATAR = 256;

    public const TAILLE_MINIATURE = 64;

    private const TYPES = [IMAGETYPE_JPEG => 'image/jpeg', IMAGETYPE_PNG => 'image/png', IMAGETYPE_WEBP => 'image/webp'];

    /** Format de sortie : WebP si GD le gère, sinon JPEG. */
    public static function extensionSortie(): string
    {
        return function_exists('imagewebp') ? 'webp' : 'jpg';
    }

    public static function typeMime(string $extension): string
    {
        return $extension === 'webp' ? 'image/webp' : 'image/jpeg';
    }

    /**
     * @return array{avatar: string, miniature: string, extension: string} octets des deux images ré-encodées
     *
     * @throws ImageInvalide
     */
    public function traiter(string $octets): array
    {
        if (! extension_loaded('gd')) {
            throw new ImageInvalide(__('profile.error_gd'));
        }

        if ($octets === '' || strlen($octets) > self::TAILLE_MAX_OCTETS) {
            throw new ImageInvalide(__('profile.error_size', ['max' => (int) (self::TAILLE_MAX_OCTETS / 1048576)]));
        }

        // Dimensions lues dans l'en-tête, avant tout décodage (une image géante épuiserait la mémoire).
        $infos = @getimagesizefromstring($octets);
        $type = is_array($infos) ? $infos[2] : null;

        if ($type === null || ! isset(self::TYPES[$type]) || $this->mimeReel($octets) !== self::TYPES[$type]) {
            throw new ImageInvalide(__('profile.error_type'));
        }

        [$largeur, $hauteur] = [$infos[0], $infos[1]];

        if ($largeur < self::COTE_MIN || $hauteur < self::COTE_MIN) {
            throw new ImageInvalide(__('profile.error_too_small', ['min' => self::COTE_MIN]));
        }

        if ($largeur > self::COTE_MAX || $hauteur > self::COTE_MAX) {
            throw new ImageInvalide(__('profile.error_too_large', ['max' => self::COTE_MAX]));
        }

        $source = @imagecreatefromstring($octets);

        if (! $source instanceof GdImage) {
            throw new ImageInvalide(__('profile.error_type'));
        }

        if ($type === IMAGETYPE_JPEG) {
            $source = $this->redresser($source, $octets);
        }

        $extension = self::extensionSortie();
        $avatar = $this->carre($source, self::TAILLE_AVATAR);
        $miniature = $this->carre($source, self::TAILLE_MINIATURE);

        try {
            return [
                'avatar' => $this->encoder($avatar, $extension),
                'miniature' => $this->encoder($miniature, $extension),
                'extension' => $extension,
            ];
        } finally {
            unset($source, $avatar, $miniature);
        }
    }

    private function mimeReel(string $octets): ?string
    {
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($octets);

        return is_string($mime) ? $mime : null;
    }

    /** Applique l'orientation EXIF (photos de téléphone) : les métadonnées elles-mêmes ne sont pas recopiées. */
    private function redresser(GdImage $image, string $octets): GdImage
    {
        if (! function_exists('exif_read_data')) {
            return $image;
        }

        $exif = @exif_read_data('data://image/jpeg;base64,'.base64_encode($octets));
        $angle = match (is_array($exif) ? ($exif['Orientation'] ?? 1) : 1) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };

        if ($angle === 0) {
            return $image;
        }

        $tourne = imagerotate($image, $angle, 0);

        return $tourne instanceof GdImage ? $tourne : $image;
    }

    /** Recadrage carré centré puis réduction. */
    private function carre(GdImage $source, int $cote): GdImage
    {
        $largeur = imagesx($source);
        $hauteur = imagesy($source);
        $arete = min($largeur, $hauteur);

        $sortie = imagecreatetruecolor($cote, $cote);
        imagealphablending($sortie, false);
        imagesavealpha($sortie, true);
        imagefill($sortie, 0, 0, (int) imagecolorallocatealpha($sortie, 255, 255, 255, 127));
        imagecopyresampled($sortie, $source, 0, 0, intdiv($largeur - $arete, 2), intdiv($hauteur - $arete, 2), $cote, $cote, $arete, $arete);

        return $sortie;
    }

    private function encoder(GdImage $image, string $extension): string
    {
        ob_start();

        if ($extension === 'webp') {
            imagewebp($image, null, 82);
        } else {
            // JPEG sans transparence : fond blanc.
            $fond = imagecreatetruecolor(imagesx($image), imagesy($image));
            imagefill($fond, 0, 0, (int) imagecolorallocate($fond, 255, 255, 255));
            imagealphablending($fond, true);
            imagecopy($fond, $image, 0, 0, 0, 0, imagesx($image), imagesy($image));
            imagejpeg($fond, null, 85);
        }

        $octets = (string) ob_get_clean();

        if ($octets === '') {
            throw new ImageInvalide(__('profile.error_type'));
        }

        return $octets;
    }
}
