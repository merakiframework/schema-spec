<?php
declare(strict_types=1);

namespace Meraki\SchemaSpec;

/**
 * Everything wrong with a language pack, and what it has no wording for, judged by the format.
 *
 * A pack is a directory of `.mfr` files named for the locale they hold — en.mfr, en_AU.mfr. Each
 * file's entries, read as an object of key to message, are what language-pack-v1.json validates, and
 * this gives the same verdict on them as any JSON Schema validator would; it only says more about
 * why. What a schema cannot see — how a file is laid out, whether its name and its `@locale`
 * agree, whether a variant has a base to vary from — is checked here as well.
 */
final class PackChecker
{
	/**
	 * Placeholders, with the escapes and quoted literals that may hide something that looks like
	 * one consumed first: in `\{$x}` and `{|{$x|}` nothing names $x.
	 */
	private const PLACEHOLDERS = '/\\\\.|\{[ \t]*\|(?:[^\\\\|}]|\\\\[\\\\{}|])*\|[ \t]*\}|\{[ \t]*\$([^\s}:@|]*)/';

	public function __construct(private readonly Vocabulary $vocabulary)
	{
	}

	/**
	 * @return list<string> every problem with the pack in $directory, sorted; none means it is valid
	 */
	public function check(string $directory): array
	{
		if (!is_dir($directory)) {
			return [sprintf('There is no directory at "%s".', $directory)];
		}

		$files = $this->files($directory);

		if ($files === []) {
			return [sprintf('"%s" holds no .mfr files, so it is not a language pack.', $directory)];
		}

		$problems = [];

		foreach ($files as $tag => $path) {
			$file = basename($path);
			$named = basename($path, '.mfr');
			$base = self::baseOf($tag);

			if ($base !== null && !isset($files[$base])) {
				$written = substr(str_replace('-', '_', $named), 0, strlen($base));
				$problems[] = sprintf(
					'%s is a variation of "%s", but there is no %s.mfr for it to vary from.',
					$file,
					$written,
					$written,
				);
			}

			try {
				$resource = Resource::fromFile($path);
			} catch (UnreadableResource $unreadable) {
				$problems[] = $unreadable->getMessage();

				continue;
			}

			if (self::normalise($resource->locale) !== self::normalise($tag)) {
				$problems[] = sprintf(
					'%s: @locale is "%s" but the file is named for "%s". Nothing would ever load it.',
					$file,
					$resource->locale,
					$named,
				);
			}

			foreach ($resource->entries as $key => $message) {
				array_push($problems, ...$this->problemsWith($file, (string) $key, $message));
			}
		}

		sort($problems);

		return $problems;
	}

	/**
	 * What each locale has no wording for, with its base laid under it: en_AU says nothing for a
	 * key only when en does not either. Only locales with something missing are listed.
	 *
	 * @return array<string, list<string>> locale, as its file is named => keys, sorted
	 */
	public function missing(string $directory): array
	{
		if (!is_dir($directory)) {
			return [];
		}

		$files = $this->files($directory);
		$entries = [];

		foreach ($files as $tag => $path) {
			try {
				$entries[$tag] = Resource::fromFile($path)->entries;
			} catch (UnreadableResource) {
				$entries[$tag] = [];
			}
		}

		$required = $this->vocabulary->requiredKeys();
		$missing = [];

		foreach ($files as $tag => $path) {
			$covered = [];

			for ($rung = $tag; $rung !== null; $rung = self::baseOf($rung)) {
				$covered += $entries[$rung] ?? [];
			}

			$gaps = array_values(array_diff($required, array_map(strval(...), array_keys($covered))));

			if ($gaps !== []) {
				$missing[basename($path, '.mfr')] = $gaps;
			}
		}

		return $missing;
	}

	/**
	 * @return list<string>
	 */
	private function problemsWith(string $file, string $key, string $message): array
	{
		$family = $this->vocabulary->familyOf($key);

		if ($family === null) {
			return [sprintf('%s: "%s" is not a key language-pack-v1.json lists.', $file, $key)];
		}

		$available = $this->vocabulary->variablesFor($family);
		$problems = [];

		foreach (self::variablesIn($message) as $variable) {
			if (!in_array($variable, $available, true)) {
				$problems[] = sprintf(
					'%s: "%s" uses $%s, which nothing supplies here. Available: %s.',
					$file,
					$key,
					$variable,
					$available === [] ? '(nothing)' : '$' . implode(', $', $available),
				);
			}
		}

		// With every variable one the key supplies, the schema's own pattern decides; otherwise
		// the message is refused already, and this only says whether its syntax is wrong too.
		$renderable = $problems === []
			? $this->vocabulary->allows($family, $message)
			: $this->vocabulary->isRenderable($message);

		if (!$renderable) {
			$problems[] = sprintf(
				'%s: "%s" is not a message every implementation can render. A message is text, the escapes'
				. ' \\\\ \\{ \\} \\|, quoted literals such as {|, |} and {$variable} placeholders — no functions,'
				. ' selection, declarations or markup.',
				$file,
				$key,
			);
		}

		return $problems;
	}

	/**
	 * @return list<string> every variable a message names, in order of first appearance
	 */
	private static function variablesIn(string $message): array
	{
		preg_match_all(self::PLACEHOLDERS, $message, $matches);

		return array_values(array_unique(array_filter(
			$matches[1],
			static fn(string $name): bool => $name !== '',
		)));
	}

	/**
	 * @return array<string, string> the locale each file is named for, normalised => its path
	 */
	private function files(string $directory): array
	{
		$files = [];

		foreach (glob(rtrim($directory, '/') . '/*.mfr') ?: [] as $path) {
			$files[self::normalise(basename($path, '.mfr'))] = $path;
		}

		ksort($files);

		return $files;
	}

	/** The locale a variant varies from: fr for fr_CA, zh_hant for zh_hant_tw; none for fr. */
	private static function baseOf(string $tag): ?string
	{
		$tag = self::normalise($tag);
		$split = strrpos($tag, '_');

		return $split === false ? null : substr($tag, 0, $split);
	}

	/** en-AU, en_au and en_AU are one locale. */
	private static function normalise(string $tag): string
	{
		return strtolower(str_replace('-', '_', trim($tag)));
	}
}
