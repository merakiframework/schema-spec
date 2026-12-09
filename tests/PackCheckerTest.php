<?php
declare(strict_types=1);

namespace Meraki\SchemaSpec\Tests;

use Meraki\SchemaSpec\PackChecker;
use Meraki\SchemaSpec\Resource;
use Meraki\SchemaSpec\UnreadableResource;
use Meraki\SchemaSpec\Vocabulary;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * What a language pack's own CI is told about it, by the format rather than by any implementation.
 */
#[CoversClass(PackChecker::class)]
#[CoversClass(Resource::class)]
#[CoversClass(UnreadableResource::class)]
final class PackCheckerTest extends TestCase
{
	use PackDirectory;

	private PackChecker $checker;

	protected function setUp(): void
	{
		$this->checker = new PackChecker(Vocabulary::bundled());
	}

	/** @return list<string> */
	private function check(string $source, string $file = 'en.mfr'): array
	{
		return $this->checker->check($this->pack([$file => $source]));
	}

	#[Test]
	public function a_pack_written_in_the_formats_terms_has_nothing_wrong_with_it(): void
	{
		$this->assertSame([], $this->check(<<<'MFR'
			# A comment, and a blank line below.

			@locale = en
			kind.email-address = email address
			list.separator = {|, |}
			shape.unreadable = That is not a valid {$kind}.
			minLength = Use at least {$bound} characters.
			password.minLength = Choose a passphrase of at least {$bound} characters.
			address.postal_code.postalCodeFormat = That is not a valid {$part}.
			MFR));
	}

	#[Test]
	public function a_key_the_format_does_not_list_is_named(): void
	{
		$this->assertSame(
			['en.mfr: "Password.minLength" is not a key language-pack-v1.json lists.'],
			$this->check("@locale = en\nPassword.minLength = Too short."),
		);
	}

	#[Test]
	public function a_variable_nothing_supplies_is_named_with_what_is_available(): void
	{
		$this->assertSame(
			['en.mfr: "minLength" uses $minimum, which nothing supplies here. Available: $field, $kind, $part, $bound.'],
			$this->check("@locale = en\nminLength = Use at least {\$minimum} characters."),
		);
	}

	#[Test]
	public function a_shape_message_may_not_name_a_part_or_a_bound(): void
	{
		$this->assertSame(
			['en.mfr: "shape.missing" uses $part, which nothing supplies here. Available: $field, $kind.'],
			$this->check("@locale = en\nshape.missing = Enter the {\$part}."),
		);
	}

	#[Test]
	public function a_word_names_nothing(): void
	{
		$this->assertSame(
			['en.mfr: "kind.text" uses $kind, which nothing supplies here. Available: (nothing).'],
			$this->check("@locale = en\nkind.text = a {\$kind}"),
		);
	}

	#[Test]
	public function messageformat_beyond_what_every_implementation_renders_is_refused(): void
	{
		foreach (['{$bound :number}', '.match {$bound}', 'a } b', 'a \\n b', '{|a|b|}', '{{quoted}}', '{#b}x{/b}'] as $message) {
			$problems = $this->check("@locale = en\nminLength = {$message}");

			$this->assertCount(1, $problems, $message);
			$this->assertStringContainsString('"minLength" is not a message every implementation can render', $problems[0], $message);
		}
	}

	#[Test]
	public function escapes_and_quoted_literals_are_text(): void
	{
		$this->assertSame([], $this->check("@locale = en\nminLength = \\{ \\} \\\\ \\| {|a\\|b|} {|a\\\\|} { \$bound } a | b"));
	}

	#[Test]
	public function a_line_that_is_not_an_entry_is_named_with_its_line(): void
	{
		$problems = $this->check("@locale = en\n\nthis is not an entry");

		$this->assertCount(1, $problems);
		$this->assertStringEndsWith('en.mfr:3: "this is not an entry" is not a comment, a "@name = value" or a "key = message".', $problems[0]);
	}

	#[Test]
	public function a_key_written_twice_is_refused(): void
	{
		$problems = $this->check("@locale = en\nminLength = a\nminLength = b");

		$this->assertCount(1, $problems);
		$this->assertStringEndsWith('en.mfr:3: "minLength" is already defined in this file.', $problems[0]);
	}

	#[Test]
	public function a_file_must_say_what_language_it_is_in(): void
	{
		$problems = $this->check('minLength = a');

		$this->assertCount(1, $problems);
		$this->assertStringEndsWith('en.mfr: has no "@locale". Every resource must say what language it is in.', $problems[0]);
	}

	#[Test]
	public function a_locale_that_disagrees_with_its_file_name_is_unreachable(): void
	{
		$this->assertSame(
			['de.mfr: @locale is "fr" but the file is named for "de". Nothing would ever load it.'],
			$this->check("@locale = fr\nminLength = x", 'de.mfr'),
		);
	}

	#[Test]
	public function a_locale_is_matched_whatever_its_case_or_separator(): void
	{
		$this->assertSame([], $this->checker->check($this->pack([
			'en.mfr' => "@locale = en\nminLength = x",
			'en_AU.mfr' => "@locale = en-au\npart.postal_code = postcode",
		])));
	}

	#[Test]
	public function a_variant_needs_its_base(): void
	{
		$this->assertSame(
			['fr_CA.mfr is a variation of "fr", but there is no fr.mfr for it to vary from.'],
			$this->check("@locale = fr_CA\nminLength = x", 'fr_CA.mfr'),
		);
	}

	#[Test]
	public function a_directory_with_no_pack_in_it_says_so(): void
	{
		$empty = $this->pack([]);

		$this->assertSame([sprintf('"%s" holds no .mfr files, so it is not a language pack.', $empty)], $this->checker->check($empty));
		$this->assertSame(['There is no directory at "/nowhere/at/all".'], $this->checker->check('/nowhere/at/all'));
	}

	#[Test]
	public function coverage_is_what_each_locale_says_nothing_for_with_its_base_laid_under_it(): void
	{
		$required = Vocabulary::bundled()->requiredKeys();
		$base = "@locale = en\n" . implode("\n", array_map(static fn(string $key): string => "{$key} = x", $required));

		$missing = $this->checker->missing($this->pack([
			'en.mfr' => str_replace("\nminLength = x", '', $base),
			'en_AU.mfr' => "@locale = en_AU\nminLength = y",
		]));

		$this->assertSame(['en' => ['minLength']], $missing, 'en_AU inherits everything else from en, and adds the one en lacks');
	}

	#[Test]
	public function the_specific_rungs_and_the_words_with_defaults_are_never_required(): void
	{
		$required = Vocabulary::bundled()->requiredKeys();

		$this->assertContains('minLength', $required);
		$this->assertContains('kind.credit-card', $required);
		$this->assertContains('part.postal_code', $required);
		$this->assertContains('shape.interrupted', $required);
		$this->assertNotContains('password.minLength', $required);
		$this->assertNotContains('list.separator', $required);
		$this->assertNotContains('bound.true', $required);
	}
}
