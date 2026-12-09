<?php
declare(strict_types=1);

namespace Meraki\SchemaSpec;

use InvalidArgumentException;

/**
 * A `.mfr` file that could not be read as one: a line that is not `key = message`, a key written
 * twice, no `@locale`. Lists every problem in the file, each naming the file, and the line when
 * there is one.
 */
final class UnreadableResource extends InvalidArgumentException
{
	/**
	 * @param list<string> $problems
	 */
	private function __construct(public readonly array $problems)
	{
		parent::__construct(implode("\n", $problems));
	}

	/**
	 * @param list<string> $problems
	 */
	public static function because(array $problems): self
	{
		return new self($problems);
	}

	public static function at(string $origin, int $line, string $why): self
	{
		return new self([self::line($origin, $line, $why)]);
	}

	public static function in(string $origin, string $why): self
	{
		return new self([self::file($origin, $why)]);
	}

	/** A problem with one line, as {@see self::at()} words it. */
	public static function line(string $origin, int $line, string $why): string
	{
		return sprintf('%s:%d: %s', $origin, $line, $why);
	}

	/** A problem with the whole file, as {@see self::in()} words it. */
	public static function file(string $origin, string $why): string
	{
		return "{$origin}: {$why}";
	}
}
