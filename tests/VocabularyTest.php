<?php
declare(strict_types=1);

namespace Meraki\SchemaSpec\Tests;

use Meraki\SchemaSpec\MessageFamily;
use Meraki\SchemaSpec\Vocabulary;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * language-pack-v1.json says some things twice — once as lists a person reads, once as patterns a
 * JSON Schema validator runs — and these hold the two sayings together.
 */
#[CoversClass(Vocabulary::class)]
#[CoversClass(MessageFamily::class)]
final class VocabularyTest extends TestCase
{
	/** @return array<string, mixed> */
	private static function definition(): array
	{
		$definition = json_decode((string) file_get_contents(dirname(__DIR__) . '/language-pack-v1.json'), true);
		self::assertIsArray($definition);

		return $definition;
	}

	#[Test]
	public function the_bundled_vocabulary_is_the_edition_it_says_it_is(): void
	{
		$this->assertSame(Vocabulary::EDITION, self::definition()['$id']);
	}

	/** @return iterable<string, array{MessageFamily}> */
	public static function families(): iterable
	{
		foreach (MessageFamily::cases() as $family) {
			yield $family->value => [$family];
		}
	}

	/**
	 * The patternProperties a JSON Schema validator uses to pick a message's rules pick the same
	 * family for every key as the lists this checker reads.
	 */
	#[Test]
	#[DataProvider('families')]
	public function every_key_in_a_family_is_held_to_that_familys_text(MessageFamily $family): void
	{
		$definition = self::definition();
		$text = '#/$defs/' . $family->textDefinition();

		foreach ($definition['$defs'][$family->value]['enum'] as $key) {
			$matched = [];

			foreach ($definition['patternProperties'] as $pattern => $schema) {
				if (preg_match('#' . $pattern . '#u', $key) === 1) {
					$matched[] = $schema['$ref'];
				}
			}

			$this->assertSame([$text], $matched, $key);
		}
	}

	/**
	 * A family's pattern names exactly the variables its list does, so the two cannot disagree
	 * about what `{$part}` in a shape message is.
	 */
	#[Test]
	#[DataProvider('families')]
	public function a_familys_text_names_exactly_its_variables(MessageFamily $family): void
	{
		$vocabulary = Vocabulary::bundled();
		$allowed = $vocabulary->variablesFor($family);

		foreach (['field', 'kind', 'part', 'bound'] as $variable) {
			$this->assertSame(
				in_array($variable, $allowed, true),
				$vocabulary->allows($family, "a {\$$variable} b"),
				"{$family->value} and \${$variable}",
			);
		}
	}

	#[Test]
	public function a_key_names_the_variables_of_its_family(): void
	{
		$vocabulary = Vocabulary::bundled();

		$this->assertSame(['field', 'kind', 'part', 'bound'], $vocabulary->variablesOf('password.minLength'));
		$this->assertSame(['field', 'kind'], $vocabulary->variablesOf('shape.missing'));
		$this->assertSame([], $vocabulary->variablesOf('kind.text'));
		$this->assertNull($vocabulary->variablesOf('Password.minLength'));
	}

	#[Test]
	public function a_key_belongs_to_one_family_or_to_none(): void
	{
		$vocabulary = Vocabulary::bundled();

		$this->assertSame(MessageFamily::Word, $vocabulary->familyOf('kind.credit-card'));
		$this->assertSame(MessageFamily::Word, $vocabulary->familyOf('list.separator'));
		$this->assertSame(MessageFamily::Shape, $vocabulary->familyOf('money.shape.unreadable'));
		$this->assertSame(MessageFamily::Violation, $vocabulary->familyOf('address.postal_code.postalCodeFormat'));
		$this->assertNull($vocabulary->familyOf('Money.shape.unreadable'));
		$this->assertCount(count(array_unique($vocabulary->keys())), $vocabulary->keys());
	}

	/**
	 * Complete means a sentence for every failure — each shape problem, each check — and every word
	 * a sentence is built from: a name for each kind and part, a list's separators, yes and no.
	 */
	#[Test]
	public function a_complete_pack_needs_every_generic_rung_and_every_word(): void
	{
		$defs = self::definition()['$defs'];
		$expected = [
			...array_values(array_filter(
				$defs['word']['enum'],
				static fn(string $key): bool => str_starts_with($key, 'list.') || str_starts_with($key, 'bound.'),
			)),
			...array_map(static fn(string $problem): string => "shape.{$problem}", $defs['shapeProblem']['enum']),
			...$defs['check']['enum'],
			...array_map(static fn(string $kind): string => "kind.{$kind}", $defs['kind']['enum']),
			...array_map(static fn(string $part): string => "part.{$part}", $defs['part']['enum']),
		];
		sort($expected);

		$this->assertSame($expected, Vocabulary::bundled()->requiredKeys());
	}
}
