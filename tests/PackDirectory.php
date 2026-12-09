<?php
declare(strict_types=1);

namespace Meraki\SchemaSpec\Tests;

/**
 * A language pack written to a temporary directory for one test, and removed after it.
 */
trait PackDirectory
{
	/** @var list<string> */
	private array $directories = [];

	/**
	 * @param array<string, string> $files file name => contents
	 */
	private function pack(array $files): string
	{
		$directory = sys_get_temp_dir() . '/schema-spec-pack-' . bin2hex(random_bytes(6));
		mkdir($directory);
		$this->directories[] = $directory;

		foreach ($files as $name => $contents) {
			file_put_contents("{$directory}/{$name}", $contents);
		}

		return $directory;
	}

	protected function tearDown(): void
	{
		foreach ($this->directories as $directory) {
			foreach (glob("{$directory}/*") ?: [] as $file) {
				unlink($file);
			}

			rmdir($directory);
		}

		$this->directories = [];
	}
}
