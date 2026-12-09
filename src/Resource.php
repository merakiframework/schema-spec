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
	 * @throws UnreadableResource listing everything wrong with the file
	 */
	public static function fromFile(string $path): self
	{
		return self::from(self::readFile($path));
	}

	/**
	 * @param string $origin what to call this in a problem, usually the file's name
	 * @throws UnreadableResource listing everything wrong with the source
	 */
	public static function parse(string $source, string $origin): self
	{
		return self::from(self::read($source, $origin));
	}

	/** What a file says and everything wrong with it, without refusing it. */
	public static function readFile(string $path): ResourceReading
	{
		$source = @file_get_contents($path);

		if ($source === false) {
			return new ResourceReading(null, [], [UnreadableResource::file(basename($path), 'cannot be read.')]);
		}

		return self::read($source, basename($path));
	}

	/**
	 * What a source says and everything wrong with it, without refusing it.
	 *
	 * @param string $origin what to call this in a problem, usually the file's name
	 */
	public static function read(string $source, string $origin): ResourceReading
	{
		$entries = [];
		$metadata = [];
		$problems = [];

		foreach (preg_split('/\r\n|\n|\r/', $source) ?: [] as $index => $raw) {
			$number = $index + 1;
			$line = trim($raw);

			if ($line === '' || str_starts_with($line, '#')) {
				continue;
			}

			$split = strpos($line, '=');

			if ($split === false) {
				$problems[] = UnreadableResource::line($origin, $number, sprintf(
					'"%s" is not a comment, a "@name = value" or a "key = message".',
					$line,
				));

				continue;
			}

			$at = str_starts_with($line, '@');
			$key = trim(substr($line, 0, $split));
			$value = trim(substr($line, $split + 1));
			$name = $at ? substr($key, 1) : $key;

			if (preg_match(self::KEY, $name) !== 1) {
				$problems[] = UnreadableResource::line($origin, $number, sprintf('"%s" is not a valid key.', $key));

				continue;
			}

			if ($at ? isset($metadata[$name]) : isset($entries[$name])) {
				$problems[] = UnreadableResource::line($origin, $number, sprintf('"%s" is already defined in this file.', $key));

				continue;
			}

			if ($at) {
				$metadata[$name] = $value;
			} else {
				$entries[$name] = $value;
			}
		}

		$locale = ($metadata['locale'] ?? '') === '' ? null : $metadata['locale'];

		if ($locale === null) {
			$problems[] = UnreadableResource::file($origin, 'has no "@locale". Every resource must say what language it is in.');
		}

		return new ResourceReading($locale, $entries, $problems);
	}

	/**
	 * @throws UnreadableResource
	 */
	private static function from(ResourceReading $reading): self
	{
		if ($reading->problems !== [] || $reading->locale === null) {
			throw UnreadableResource::because($reading->problems);
		}

		return new self($reading->locale, $reading->entries);
	}
}
