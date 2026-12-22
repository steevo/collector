<?php
/**
 * @package     Collector
 * @copyright   Copyright (C) 2010 - 2026 Philippe Ousset. All rights reserved.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Steevo\Component\Collector\Administrator\Classes\Field\Image;

\defined('_JEXEC') or die;

use Joomla\CMS\Application\ApplicationHelper;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Utility\Utility;
use Joomla\Filesystem\Folder;

/**
 * Image envoyée depuis un formulaire du site par un membre qui n'a pas accès au gestionnaire de médias.
 *
 * Le fichier reçu n'est jamais conservé tel quel : l'image est redessinée puis enregistrée sous un nom et une
 * extension choisis ici. Elle est ainsi ramenée à une taille raisonnable et perd tout ce qui n'est pas l'image
 * (position GPS des photos de téléphone, code caché dans le fichier…).
 */
class ImageUpload
{
	/** Plus grand côté de l'image enregistrée, en pixels */
	private const MAX_SIDE = 1600;

	/** Formats acceptés, et extension de l'image enregistrée */
	private const FORMATS = [
		IMAGETYPE_JPEG => 'jpg',
		IMAGETYPE_PNG  => 'png',
		IMAGETYPE_GIF  => 'png',
		IMAGETYPE_WEBP => 'webp',
	];

	/** Types proposés par la fenêtre de choix du navigateur */
	public const ACCEPT = 'image/jpeg,image/png,image/webp,image/gif';

	/**
	 * Taille maximale d'un envoi, en octets : la plus petite des limites de PHP et du gestionnaire de médias
	 */
	public static function maxBytes(): int
	{
		$php   = (int) Utility::getMaxUploadSize();
		$media = (int) ComponentHelper::getParams('com_media')->get('upload_maxsize', 10) * 1024 * 1024;

		return $php && $media ? min($php, $media) : ($php ?: $media);
	}

	/**
	 * Nombre de mégaoctets, pour les messages (l'unité est dans leur traduction)
	 */
	public static function megabytes(int $bytes): string
	{
		return (string) round($bytes / 1024 / 1024, 1);
	}

	/**
	 * Enregistre l'image envoyée.
	 *
	 * @param   array|null  $file    Fichier reçu (élément de $_FILES)
	 * @param   string      $folder  Dossier de destination, relatif à la racine du site
	 *
	 * @return  string  Chemin de l'image, relatif à la racine du site
	 *
	 * @throws  \RuntimeException  Fichier refusé (message destiné à l'utilisateur)
	 */
	public static function store(?array $file, string $folder): string
	{
		$tmp   = (string) ($file['tmp_name'] ?? '');
		$error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
		$max   = self::maxBytes();

		if (\in_array($error, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || ($max && (int) ($file['size'] ?? 0) > $max)) {
			throw new \RuntimeException(Text::sprintf('COM_COLLECTOR_IMAGE_UPLOAD_TOO_BIG', self::megabytes($max)));
		}

		if ($error !== UPLOAD_ERR_OK || !is_uploaded_file($tmp)) {
			throw new \RuntimeException(Text::_('COM_COLLECTOR_IMAGE_UPLOAD_ERROR'));
		}

		return self::write($tmp, (string) ($file['name'] ?? ''), $folder);
	}

	/**
	 * Redessine l'image et l'enregistre dans le dossier
	 */
	private static function write(string $source, string $name, string $folder): string
	{
		$info = @getimagesize($source);

		if (!$info || !isset(self::FORMATS[$info[2]]) || $info[0] < 1 || $info[1] < 1) {
			throw new \RuntimeException(Text::_('COM_COLLECTOR_IMAGE_UPLOAD_FORMAT'));
		}

		// Une image décompressée occupe environ 5 octets par point : au-delà de la mémoire de PHP, la page s'arrêterait
		$limit = self::memoryLimit();

		if ($limit && memory_get_usage() + $info[0] * $info[1] * 5 + self::MAX_SIDE ** 2 * 5 > $limit) {
			throw new \RuntimeException(Text::_('COM_COLLECTOR_IMAGE_UPLOAD_DIMENSIONS'));
		}

		$extension = self::FORMATS[$info[2]];
		$image     = @imagecreatefromstring((string) file_get_contents($source));

		if (!$image) {
			throw new \RuntimeException(Text::_('COM_COLLECTOR_IMAGE_UPLOAD_FORMAT'));
		}

		$image = self::resize($image);

		// Photo prise téléphone tourné : le sens est une information du fichier, perdue en redessinant l'image
		if ($info[2] === IMAGETYPE_JPEG && \function_exists('exif_read_data')) {
			$image = self::orient($image, (int) ((@exif_read_data($source))['Orientation'] ?? 1));
		}

		if (!is_dir(JPATH_ROOT . '/' . $folder) && !Folder::create(JPATH_ROOT . '/' . $folder)) {
			throw new \RuntimeException(Text::_('COM_COLLECTOR_IMAGE_UPLOAD_ERROR'));
		}

		// Nom d'origine, utile à qui valide la proposition, et une partie aléatoire : jamais d'image remplacée
		$base = trim(substr(ApplicationHelper::stringURLSafe(pathinfo($name, PATHINFO_FILENAME)), 0, 40), '-');
		$path = $folder . '/' . ($base !== '' ? $base : 'image') . '-' . bin2hex(random_bytes(5)) . '.' . $extension;
		$file = JPATH_ROOT . '/' . $path;

		$written = match ($extension) {
			'jpg'  => imagejpeg($image, $file, 85),
			'png'  => imagepng($image, $file, 7),
			'webp' => \function_exists('imagewebp') && imagewebp($image, $file, 85),
		};

		if (!$written) {
			@unlink($file);

			throw new \RuntimeException(Text::_('COM_COLLECTOR_IMAGE_UPLOAD_ERROR'));
		}

		return $path;
	}

	/**
	 * Image en vraies couleurs, réduite si besoin (transparence gardée)
	 */
	private static function resize(\GdImage $image): \GdImage
	{
		$width  = imagesx($image);
		$height = imagesy($image);
		$ratio  = min(1, self::MAX_SIDE / max($width, $height));
		$newW   = max(1, (int) round($width * $ratio));
		$newH   = max(1, (int) round($height * $ratio));
		$new    = imagecreatetruecolor($newW, $newH);

		imagealphablending($new, false);
		imagesavealpha($new, true);
		imagefill($new, 0, 0, imagecolorallocatealpha($new, 255, 255, 255, 127));
		imagecopyresampled($new, $image, 0, 0, 0, 0, $newW, $newH, $width, $height);

		return $new;
	}

	/**
	 * Remet à l'endroit une photo d'après son orientation EXIF (1 à 8)
	 */
	private static function orient(\GdImage $image, int $orientation): \GdImage
	{
		if (\in_array($orientation, [2, 4, 5, 7], true)) {
			imageflip($image, $orientation === 4 ? IMG_FLIP_VERTICAL : IMG_FLIP_HORIZONTAL);
		}

		$angle = [3 => 180, 5 => 90, 6 => -90, 7 => -90, 8 => 90][$orientation] ?? 0;

		return $angle ? (imagerotate($image, $angle, 0) ?: $image) : $image;
	}

	/**
	 * Mémoire accordée à PHP, en octets (0 : sans limite)
	 */
	private static function memoryLimit(): int
	{
		$value = trim((string) \ini_get('memory_limit'));

		if ($value === '' || $value === '-1') {
			return 0;
		}

		return (int) ((float) $value * (['k' => 1024, 'm' => 1024 ** 2, 'g' => 1024 ** 3][strtolower(substr($value, -1))] ?? 1));
	}
}
