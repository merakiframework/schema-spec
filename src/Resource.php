<?php
declare(strict_types=1);

namespace Meraki\SchemaSpec;

/**
 * One `.mfr` file: `key = message` lines, `#` comments, `@name = value` metadata, and a `@locale`.
 *
 * The message resource syntax ICU's MessageFormat working group is drafting, as far as a language
 * pack uses it: one message per line, the line trimmed. Read this way, a file is the object of key
 * to message that language-pack-v1.json validates.
 */
final class Resource
{
	private const KEY = '/^[A-Za-z_][A-Za-z0-9_.\-]*$/';

	/**
	 * @param array<string, string> $entries every `key = message`, as written
	 */
	private function __construct(
		public readonly string $locale,
		public readonly array $entries,
	) {
	}

	/**
	 * @throws UnreadableResource
	 */
	public static function fromFile(string $path): self
	{
		$source = @file_get_contents($path);

		if ($source === false) {
			throw UnreadableResource::in(basename($path), 'cannot be read.');
		}

		return self::parse($source, basename($path));
	}

	/**
	 * @param string $origin what to call this in a problem, usually the file's name
	 * @throws UnreadableResource
	 */
	public static function parse(string $source, string $origin): self
	{
		$entries = [];
		$metadata = [];

		foreach (preg_split('/\r\n|\n|\r/', $source) ?: [] as $index => $raw) {
			$number = $index + 1;
			$line = trim($raw);

			if ($line === '' || str_starts_with($line, '#')) {
				continue;
			}

			$split = strpos($line, '=');

			if ($split === false) {
				throw UnreadableResource::at($origin, $number, sprintf(
					'"%s" is not a comment, a "@name = value" or a "key = message".',
					$line,
				));
			}

			$at = str_starts_with($line, '@');
			$key = trim(substr($line, 0, $split));
			$value = trim(substr($line, $split + 1));
			$name = $at ? substr($key, 1) : $key;

			if (preg_match(self::KEY, $name) !== 1) {
				throw UnreadableResource::at($origin, $number, sprintf('"%s" is not a valid key.', $key));
			}

			if ($at ? isset($metadata[$name]) : isset($entries[$name])) {
				throw UnreadableResource::at($origin, $number, sprintf('"%s" is already defined in this file.', $key));
			}

			if ($at) {
				$metadata[$name] = $value;
			} else {
				$entries[$name] = $value;
			}
		}

		if (($metadata['locale'] ?? '') === '') {
			throw UnreadableResource::in($origin, 'has no "@locale". Every resource must say what language it is in.');
		}

		return new self($metadata['locale'], $entries);
	}
}
