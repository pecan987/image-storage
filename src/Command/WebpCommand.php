<?php declare(strict_types = 1);

namespace Contributte\ImageStorage\Command;

use Contributte\ImageStorage\WebpVariant;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Creates the missing WebP copies of the thumbnails that already exist. Can be stopped and run again at any time.
 */
class WebpCommand extends Command
{

	/** @var string */
	protected static $defaultName = 'image-storage:webp';

	/** @var string */
	private $data_path;

	/** @var int */
	private $quality;

	public function __construct(string $data_path, int $quality)
	{
		parent::__construct();
		$this->data_path = $data_path;
		$this->quality = $quality;
	}

	protected function configure(): void
	{
		$this->setName('image-storage:webp');
		$this->setDescription('Creates missing WebP copies of existing thumbnails');
		$this->addOption('dry-run', null, InputOption::VALUE_NONE, 'Only count what is missing');
		$this->addOption('limit', null, InputOption::VALUE_REQUIRED, 'Stop after this many new files', '0');
		$this->addOption('min-free', null, InputOption::VALUE_REQUIRED, 'Stop when the disk has less free space (MB)', '2048');
	}

	protected function execute(InputInterface $input, OutputInterface $output): int
	{
		$dryRun = (bool) $input->getOption('dry-run');
		$limit = (int) $input->getOption('limit');
		$minFree = (int) $input->getOption('min-free') * 1024 * 1024;
		$thumbnails = $missing = $created = $failed = $before = $after = 0;

		$files = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator($this->data_path, \FilesystemIterator::SKIP_DOTS),
			\RecursiveIteratorIterator::LEAVES_ONLY,
			\RecursiveIteratorIterator::CATCH_GET_CHILD
		);

		foreach ($files as $file) {
			$path = $file->getPathname();
			if (!WebpVariant::isThumbnail($path) || !is_file($path)) {
				continue;
			}

			$thumbnails++;
			if (WebpVariant::exists($path)) {
				continue;
			}

			$missing++;
			if ($dryRun) {
				$before += (int) filesize($path);
				continue;
			}

			if ($missing % 100 === 1 && disk_free_space($this->data_path) < $minFree) {
				$output->writeln('<error>Stopped: not enough free space on the disk.</error>');

				return 1;
			}

			if (WebpVariant::create($path, $this->quality)) {
				$created++;
				$before += (int) filesize($path);
				$after += (int) filesize($path . WebpVariant::SUFFIX);
			} else {
				$failed++;
				$output->writeln('Failed: ' . $path, OutputInterface::VERBOSITY_VERBOSE);
			}

			if ($created > 0 && $created % 1000 === 0) {
				$output->writeln(sprintf('%d created', $created));
			}

			if ($limit > 0 && $created >= $limit) {
				break;
			}
		}

		$output->writeln(sprintf(
			$dryRun
				? '%d thumbnails, %d without WebP (%.1f MB as JPG/PNG)'
				: '%d thumbnails, %d were without WebP, %d created, %d failed, %.1f MB as JPG/PNG, %.1f MB as WebP',
			...($dryRun
				? [$thumbnails, $missing, $before / 1048576]
				: [$thumbnails, $missing, $created, $failed, $before / 1048576, $after / 1048576])
		));

		return 0;
	}

}
