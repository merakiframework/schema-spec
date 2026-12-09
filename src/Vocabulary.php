<?php
declare(strict_types=1);

namespace Meraki\SchemaSpec;

use RuntimeException;

/**
 * The vocabulary in language-pack-v1.json, read for a checker: which keys there are, which family
 * each belongs to, and what a message in each family may hold.
 *
 * Nothing here is decided in PHP. The keys and variables are the file's lists, and a message is
 * judged by the same pattern a JSON Schema validator applies to it, so this checker and any other
 * validator give the same verdict on the same pack.
 */
final class Vocabulary
{
	public const EDITION = 'https://raw.githubusercontent.com/merakiframework/schema-spec/main/language-pack-v1.json';

	/** @var array<string, MessageFamily> key => family */
	private readonly array $families;

	/**
	 * @param array<string, mixed> $definition the decoded language-pack-v1.json
	 */
	private function __construct(private readonly array $definition)
	{
		$families = [];

		foreach (MessageFamily::cases() as $family) {
			foreach ($this->list($family->value) as $key) {
				$families[$key] = $family;
			}
		}

		$this->families = $families;
	}

	/** The edition this package ships. */
	public static function bundled(): self
	{
		return self::fromFile(dirname(__DIR__) . '/language-pack-v1.json');
	}

	public static function fromFile(string $path): self
	{
		$source = @file_get_contents($path);
		$definition = $source === false ? null : json_decode($source, true);

		if (!is_array($definition)) {
			throw new RuntimeException(sprintf('"%s" is not a vocabulary definition.', $path));
		}

		return new self($definition);
	}

	/** @return list<string> every key a pack may define */
	public function keys(): array
	{
		return array_keys($this->families);
	}

	/** Which family a key belongs to, or null for a key the vocabulary does not list. */
	public function familyOf(string $key): ?MessageFamily
	{
		return $this->families[$key] ?? null;
	}

	/** @return list<string> the variables a message in this family may name */
	public function variablesFor(MessageFamily $family): array
	{
		$definition = $family->variableDefinition();

		return $definition === null ? [] : $this->list($definition);
	}

	/** @return ?list<string> the variables a message under this key may name; null for a key the vocabulary does not list */
	public function variablesOf(string $key): ?array
	{
		$family = $this->familyOf($key);

		return $family === null ? null : $this->variablesFor($family);
	}

	/** Whether a message is one this family may hold: the JSON Schema's own verdict. */
	public function allows(MessageFamily $family, string $message): bool
	{
		return self::matches($this->pattern($family->textDefinition()), $message);
	}

	/**
	 * Whether a message is something every implementation can render, whatever variables it names.
	 *
	 * Separate from {@see self::allows()} only so a checker can say which of the two is wrong: the
	 * placeholders are taken out, and what is left is held to the rules for a word.
	 */
	public function isRenderable(string $message): bool
	{
		$withoutVariables = preg_replace('/\{[ \t]*\$[A-Za-z_][A-Za-z0-9_.\-]*[ \t]*\}/', '', $message);

		return $withoutVariables !== null && $this->allows(MessageFamily::Word, $withoutVariables);
	}


	/** @return list<string> the keys a complete pack defines, sorted */
	public function requiredKeys(): array
	{
		$required = $this->definition['$defs']['completePack']['required'] ?? null;

		if (!is_array($required)) {
			throw new RuntimeException('The vocabulary does not say what a complete pack needs.');
		}

		$keys = array_values(array_map(strval(...), $required));
		sort($keys);

		return $keys;
	}

	/** @return list<string> */
	private function list(string $definition): array
	{
		$listed = $this->definition['$defs'][$definition]['enum'] ?? null;

		if (!is_array($listed)) {
			throw new RuntimeException(sprintf('The vocabulary has no "%s" list.', $definition));
		}

		return array_values(array_map(strval(...), $listed));
	}

	private function pattern(string $definition): string
	{
		$pattern = $this->definition['$defs'][$definition]['pattern'] ?? null;

		if (!is_string($pattern)) {
			throw new RuntimeException(sprintf('The vocabulary has no pattern for "%s".', $definition));
		}

		return $pattern;
	}

	/**
	 * A JSON Schema pattern applied as PCRE. The vocabulary's patterns keep to what the two
	 * dialects read alike — classes, groups, lookahead, escaped punctuation — so this is a
	 * delimiter and the Unicode flag, not a translation.
	 */
	private static function matches(string $pattern, string $subject): bool
	{
		return preg_match('#' . str_replace('#', '\#', $pattern) . '#u', $subject) === 1;
	}
}
