<?php
declare(strict_types=1);

namespace Meraki\SchemaSpec\Tests;

use Meraki\SchemaSpec\PackChecker;
use Meraki\SchemaSpec\Resource;
use Meraki\SchemaSpec\Vocabulary;
use Opis\JsonSchema\Validator;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Anybody can check a pack with any JSON Schema validator and get the answer this checker gives.
 *
 * The checker is a convenience for PHP. The format is the JSON Schema, so what a pack may say is
 * decided there and this only reads it — and these hold the two to the same verdicts, entry by
 * entry and pack by pack.
 */
#[CoversNothing]
final class JsonSchemaAgreementTest extends TestCase
{
	use PackDirectory;

	private static function validator(): Validator
	{
		$validator = new Validator();
		$validator->resolver()?->registerFile(Vocabulary::EDITION, dirname(__DIR__) . '/language-pack-v1.json');

		return $validator;
	}

	/**
	 * @param array<string, string> $entries
	 */
	private static function schemaAccepts(array $entries, string $definition = ''): bool
	{
		return self::validator()->validate((object) $entries, Vocabulary::EDITION . $definition)->isValid();
	}

	/** @return iterable<string, array{string, string}> */
	public static function entries(): iterable
	{
		$messages = [
			'plain text', '', 'a | b', '\\{ \\} \\\\ \\|', '{|, |}', '{|a\\|b|}', '{|a\\\\|}', '{|a{b|}',
			'{$field}', '{ $kind }', 'at least {$bound}', 'the {$part}',
			'{$minimum}', '{$bound :number}', '.match {$bound}', '.input {$bound}', 'a } b', 'a { b',
			'a \\n b', '{|a|b|}', '{|a}b|}', '{|open', '{{quoted}}', '{#b}x{/b}', '{@attr}', '{:fn}', '{}',
			' .not a declaration once trimmed? still refused',
		];

		foreach (['minLength', 'password.minLength', 'shape.missing', 'money.shape.unreadable', 'kind.text', 'list.separator'] as $key) {
			foreach ($messages as $message) {
				yield "{$key} = {$message}" => [$key, $message];
			}
		}

		yield 'an unknown key' => ['Password.minLength', 'x'];
		yield 'a key in no family' => ['nonsense', 'x'];
	}

	#[Test]
	#[DataProvider('entries')]
	public function an_entry_the_checker_accepts_is_one_the_schema_accepts(string $key, string $message): void
	{
		$checker = new PackChecker(Vocabulary::bundled());
		$accepted = $checker->check($this->pack(['en.mfr' => "@locale = en\n{$key} = {$message}"])) === [];

		$this->assertSame(self::schemaAccepts([$key => trim($message)]), $accepted);
	}

	#[Test]
	public function a_pack_the_checker_calls_complete_is_one_the_schema_calls_complete(): void
	{
		$vocabulary = Vocabulary::bundled();
		$checker = new PackChecker($vocabulary);
		$entries = array_fill_keys($vocabulary->requiredKeys(), 'x');

		$this->assertTrue(self::schemaAccepts($entries, '#/$defs/completePack'));
		$this->assertSame([], $checker->missing($this->pack(['en.mfr' => self::resource($entries)])));

		unset($entries['minLength']);

		$this->assertFalse(self::schemaAccepts($entries, '#/$defs/completePack'));
		$this->assertSame(['en' => ['minLength']], $checker->missing($this->pack(['en.mfr' => self::resource($entries)])));
	}

	/**
	 * @param array<string, string> $entries
	 */
	private static function resource(array $entries): string
	{
		$lines = ['@locale = en'];

		foreach ($entries as $key => $message) {
			$lines[] = "{$key} = {$message}";
		}

		return implode("\n", $lines);
	}

	#[Test]
	public function a_resource_reads_as_the_object_the_schema_validates(): void
	{
		$resource = Resource::parse("# comment\n@locale = en\n\nminLength =  Use {\$bound}.  \nkind.text = text", 'en.mfr');

		$this->assertSame('en', $resource->locale);
		$this->assertSame(['minLength' => 'Use {$bound}.', 'kind.text' => 'text'], $resource->entries);
		$this->assertTrue(self::schemaAccepts($resource->entries));
	}
}
