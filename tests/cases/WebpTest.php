<?php declare(strict_types = 1);

namespace Tests;

use Contributte\ImageStorage\Command\WebpCommand;
use Contributte\ImageStorage\ImageStorage;
use Contributte\ImageStorage\Macros\Macros;
use Contributte\ImageStorage\WebpVariant;
use Latte\Engine;
use Latte\Loaders\StringLoader;
use Nette\Utils\FileSystem;
use Nette\Utils\Image as NetteImage;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Tester\Assert;

if (is_file(__DIR__ . '/../../vendor/autoload.php')) {
	require __DIR__ . '/../bootstrap.php';
}

$data = sys_get_temp_dir() . '/image-storage-webp-' . getmypid();
FileSystem::createDir($data . '/2026/03');
register_shutdown_function(static function () use ($data): void {
	FileSystem::delete($data);
});

$photo = NetteImage::fromBlank(400, 300, NetteImage::rgb(200, 30, 30));
$photo->save($data . '/2026/03/photo.jpg');
$photo->save($data . '/2026/03/photo.webp');
$logo = NetteImage::fromBlank(400, 300, NetteImage::rgb(0, 0, 0, 127));
$logo->save($data . '/2026/03/logo.png');
file_put_contents($data . '/2026/03/anim.gif', base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7'));

$storage = new ImageStorage($data, 'uploads', 'sha1_file', 'sha1', 85, 'fit', 'noimage/03/no-image.png', false);

$latte = new Engine();
$latte->setLoader(new StringLoader());
Macros::install($latte->getCompiler());
$render = static function (string $template) use ($latte, $storage): string {
	return $latte->renderToString($template, [
		'imageStorage' => $storage, 'basePath' => '', 'baseUrl' => 'https://shop.test', 'title' => 'Monitor 27" <b>&',
	]);
};

$thumb = $data . '/2026/03/photo.100x100.fit.q85.jpg';
$webp = '/uploads/2026/03/photo.100x100.fit.q85.jpg.webp';

// a new thumbnail gets its copy at once; alt and class are printed and escaped
Assert::same(
	'<img src="' . $webp . '" alt="Monitor 27&quot; &lt;b&gt;&amp;" class="thumb" itemprop="image">',
	$render("{img '2026/03/photo.jpg', '100x100', 'fit', null, 'thumb', \$title, 'image'}")
);
Assert::same(IMAGETYPE_WEBP, getimagesize($thumb . '.webp')[2]);
Assert::same(getimagesize($thumb)[0], getimagesize($thumb . '.webp')[0]);

Assert::same('<img src="' . $webp . '" alt="">', $render("{img '2026/03/photo.jpg', '100x100', 'fit'}"));
Assert::same('<img alt="x" src="' . $webp . '">', $render("<img alt=\"x\" n:img=\"'2026/03/photo.jpg', '100x100', 'fit'\">"));
Assert::same($webp, $render("{imgLink '2026/03/photo.jpg', '100x100', 'fit'}"));

// the original, absolute links and PHP callers (e-mails, feeds) keep the format
Assert::same('/uploads/2026/03/photo.jpg', $render("{imgLink '2026/03/photo.jpg'}"));
Assert::contains('photo.100x100.fit.q85.jpg"', $render("{imgAbs '2026/03/photo.jpg', '100x100', 'fit'}"));
Assert::same('https://shop.test/uploads/2026/03/photo.100x100.fit.q85.jpg', $render("{imgLinkAbs '2026/03/photo.jpg', '100x100', 'fit'}"));
Assert::same('2026/03/photo.100x100.fit.q85.jpg', $storage->fromIdentifier(['2026/03/photo.jpg', '100x100', 'fit'])->identifier);

// an uploaded photo.webp and gif have their own thumbnails
Assert::same('/uploads/2026/03/photo.100x100.fit.q85.webp', $render("{imgLink '2026/03/photo.webp', '100x100', 'fit'}"));
Assert::same('/uploads/2026/03/anim.100x100.fit.q85.gif', $render("{imgLink '2026/03/anim.gif', '100x100', 'fit'}"));

// transparency survives
$render("{img '2026/03/logo.png', '100x100', 'fit'}");
$copy = imagecreatefromwebp($data . '/2026/03/logo.100x100.fit.q85.png.webp');
Assert::same(127, imagecolorsforindex($copy, imagecolorat($copy, 5, 5))['alpha']);

// a thumbnail from before the update is served as it is until the command runs
unlink($thumb . '.webp');
Assert::same('/uploads/2026/03/photo.100x100.fit.q85.jpg', $render("{imgLink '2026/03/photo.jpg', '100x100', 'fit'}"));
Assert::false(is_file($thumb . '.webp'));

$run = static function (array $options) use ($data): string {
	$output = new BufferedOutput();
	Assert::same(0, (new WebpCommand($data, 85))->run(new ArrayInput($options), $output));

	return trim($output->fetch());
};
Assert::match('2 thumbnails, 1 without WebP (%f% MB as JPG/PNG)', $run(['--dry-run' => true]));
Assert::false(is_file($thumb . '.webp'));
Assert::match('2 thumbnails, 1 were without WebP, 1 created, 0 failed, %a%', $run(['--min-free' => '0']));
Assert::match('2 thumbnails, 0 were without WebP, 0 created, 0 failed, %a%', $run(['--min-free' => '0']));
Assert::same($webp, $render("{imgLink '2026/03/photo.jpg', '100x100', 'fit'}"));
Assert::false(is_file($data . '/2026/03/photo.jpg.webp'));

// another picture uploaded under the name of a deleted one never shows the old copy
touch($thumb . '.webp', time() - 100);
Assert::false(WebpVariant::exists($thumb));
unlink($thumb);
$old = md5_file($thumb . '.webp');
NetteImage::fromBlank(400, 300, NetteImage::rgb(0, 200, 0))->save($data . '/2026/03/photo.jpg');
$render("{img '2026/03/photo.jpg', '100x100', 'fit'}");
Assert::notSame($old, md5_file($thumb . '.webp'));

// a broken file does not break the page
file_put_contents($data . '/2026/03/bad.100x100.fit.q85.jpg', 'not a picture');
Assert::false(WebpVariant::create($data . '/2026/03/bad.100x100.fit.q85.jpg', 85));
Assert::same([], glob($data . '/2026/03/*.tmp'));

// delete() takes the copies along
file_put_contents($data . '/2026/03/photo2.jpg', 'x');
$storage->delete('2026/03/photo.jpg');
Assert::same([], glob($data . '/2026/03/photo.*'));
Assert::true(is_file($data . '/2026/03/photo2.jpg'));
echo 'OK';
