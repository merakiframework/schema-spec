<?php
declare(strict_types=1);

namespace Meraki\SchemaSpec;

/**
 * What a `.mfr` file says, beside everything wrong with how it says it.
 *
 * A stray line says nothing about the entries around it, so a reading keeps every entry it could
 * read and every problem it found, and a checker reports them all in one run rather than one per
 * fix.
 */
final class ResourceReading
{
	/**
	 * @param ?string $locale what `@locale` says, or null when the file does not say
	 * @param array<string, string> $entries every `key = message` that could be read
	 * @param list<string> $problems every line that could not be, and a missing `@locale`
	 */
	public function __construct(
		public readonly ?string $locale,
		public readonly array $entries,
		public readonly array $problems,
	) {
	}
}
