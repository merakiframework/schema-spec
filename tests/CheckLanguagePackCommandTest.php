<?php
declare(strict_types=1);

namespace Meraki\SchemaSpec\Tests;

use Meraki\SchemaSpec\Vocabulary;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * bin/check-language-pack as a pack's CI runs it: what it prints, and the exit code a build
 * passes or fails on.
 */
#[CoversNothing]
final class CheckLanguagePackCommandTest extends TestCase
{
	use PackDirectory;

	/**
	 * @param list<string> $arguments
	 * @return array{int, string, string} exit code, stdout, stderr
	 */
	private static function command(array $arguments, ?string $workingDirectory = null): array
	{
		$command = [PHP_BINARY, dirname(__DIR__) . '/bin/check-language-pack', ...$arguments];
		$process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $workingDirectory);
		self::assertIsResource($process);

		$stdout = (string) stream_get_contents($pipes[1]);
		$stderr = (string) stream_get_contents($pipes[2]);
		fclose($pipes[1]);
		fclose($pipes[2]);

		return [proc_close($process), $stdout, $stderr];
	}

	private function completePack(): string
	{
		$lines = ['@locale = en'];

		foreach (Vocabulary::bundled()->requiredKeys() as $key) {
			$lines[] = "{$key} = x";
		}

		return $this->pack(['en.mfr' => implode("\n", $lines)]);
	}

	#[Test]
	public function a_complete_pack_passes_even_when_strict(): void
	{
		$pack = $this->completePack();

		[$exit, $stdout, $stderr] = self::command([$pack, '--strict']);

		$this->assertSame(0, $exit, $stderr);
		$this->assertSame(
			"{$pack} is a valid language pack.\nEvery locale has wording for every failure the format describes.\n",
			$stdout,
		);
		$this->assertSame('', $stderr);
	}

	#[Test]
	public function an_incomplete_pack_passes_and_says_what_it_lacks(): void
	{
		$pack = $this->pack(['en.mfr' => "@locale = en\nminLength = x"]);

		[$exit, $stdout] = self::command([$pack]);

		$this->assertSame(0, $exit);
		$this->assertStringContainsString("{$pack} is a valid language pack.", $stdout);
		$this->assertMatchesRegularExpression('/^  en says nothing for \d+ of them: .*\bmaxLength\b/m', $stdout);
		$this->assertStringNotContainsString('minLength,', $stdout);
	}

	#[Test]
	public function strict_refuses_an_incomplete_pack(): void
	{
		[$exit, , $stderr] = self::command([$this->pack(['en.mfr' => "@locale = en\nminLength = x"]), '--strict']);

		$this->assertSame(1, $exit);
		$this->assertSame("Refusing because --strict was given.\n", $stderr);
	}

	#[Test]
	public function a_pack_with_something_wrong_fails_and_lists_every_problem(): void
	{
		$pack = $this->pack(['en.mfr' => "@locale = en\nPassword.minLength = x\nmaxLength = {\$maximum}"]);

		[$exit, $stdout, $stderr] = self::command([$pack]);

		$this->assertSame(1, $exit);
		$this->assertSame('', $stdout);
		$this->assertSame(
			'  en.mfr: "Password.minLength" is not a key language-pack-v1.json lists.' . "\n"
			. '  en.mfr: "maxLength" uses $maximum, which nothing supplies here. Available: $field, $kind, $part, $bound.' . "\n"
			. "\n2 problem(s) in \"{$pack}\".\n",
			$stderr,
		);
	}

	#[Test]
	public function with_no_directory_it_checks_the_one_it_runs_in(): void
	{
		$pack = $this->completePack();

		[$exit, $stdout] = self::command(['--strict'], $pack);

		$this->assertSame(0, $exit);
		$this->assertStringStartsWith('. is a valid language pack.', $stdout);
	}

	/**
	 * What a translator writes against: every key, and the variables each may name, without
	 * reading the JSON or installing an implementation.
	 */
	#[Test]
	public function keys_lists_every_key_and_what_it_may_name(): void
	{
		[$exit, $stdout, $stderr] = self::command(['--keys']);

		$this->assertSame(0, $exit, $stderr);
		$lines = explode("\n", rtrim($stdout, "\n"));

		$this->assertCount(count(Vocabulary::bundled()->keys()), $lines);
		$this->assertMatchesRegularExpression('/^password\.minLength +\$field \$kind \$part \$bound$/m', $stdout);
		$this->assertMatchesRegularExpression('/^shape\.missing +\$field \$kind$/m', $stdout);
		$this->assertMatchesRegularExpression('/^kind\.text$/m', $stdout);
		$this->assertMatchesRegularExpression('/^list\.separator$/m', $stdout);
	}

	#[Test]
	public function help_says_how_to_use_it(): void
	{
		[$exit, $stdout] = self::command(['--help']);

		$this->assertSame(0, $exit);
		$this->assertStringContainsString('check-language-pack [<dir>] [--strict]', $stdout);
		$this->assertStringContainsString('check-language-pack --keys', $stdout);
	}
}
