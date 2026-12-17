<?php declare(strict_types = 1);

namespace Contributte\ImageStorage;

/**
 * The WebP copy of a generated thumbnail, stored next to it as "<thumbnail>.webp" (photo.100x100.fit.q85.jpg.webp).
 * The whole name of the thumbnail is kept, so it can never be mistaken for a thumbnail of an uploaded photo.webp.
 */
class WebpVariant
{

	public const SUFFIX = '.webp';

	/** Names of generated thumbnails; originals have no size in the name and are left alone. */
	private const THUMBNAIL = '~\.\d+x\d+(crop\d+x\d+x\d+x\d+)?\.[a-z_+]+(\.q\d+)?\.(jpe?g|png)$~i';

	public static function isThumbnail(string $path): bool
	{
		return preg_match(self::THUMBNAIL, $path) === 1;
	}

	/** An older copy belongs to a thumbnail that has been replaced since. */
	public static function exists(string $path): bool
	{
		return is_file($path . self::SUFFIX) && filemtime($path . self::SUFFIX) >= filemtime($path);
	}

	/** Never throws: without the copy the page uses the thumbnail itself. */
	public static function create(string $path, int $quality): bool
	{
		$target = $path . self::SUFFIX;
		$temp = $target . '.' . getmypid() . '.tmp';

		try {
			if (!function_exists('imagewebp') || !self::isThumbnail($path)) {
				return false;
			}

			$image = @imagecreatefromstring((string) @file_get_contents($path));
			if ($image === false) {
				return false;
			}

			if (!imageistruecolor($image)) {
				imagepalettetotruecolor($image);
			}

			imagealphablending($image, false);
			imagesavealpha($image, true);

			// Written aside and renamed, so a visitor never gets half of a file.
			if (@imagewebp($image, $temp, $quality) && filesize($temp) > 0 && @rename($temp, $target)) {
				return true;
			}
		} catch (\Throwable $e) {
			// falls through to the cleanup
		}

		@unlink($temp);
		@unlink($target);

		return false;
	}

}
