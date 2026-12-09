<?php
declare(strict_types=1);

namespace Meraki\SchemaSpec;

use InvalidArgumentException;

/**
 * A `.mfr` file that could not be read as one: a line that is not `key = message`, a key written
 * twice, no `@locale`. Names the file, and the line when there is one.
 */
final class UnreadableResource extends InvalidArgumentException
{
	public static function at(string $origin, int $line, string $why): self
	{
		return new self(sprintf('%s:%d: %s', $origin, $line, $why));
	}

	public static function in(string $origin, string $why): self
	{
		return new self("{$origin}: {$why}");
	}
}
