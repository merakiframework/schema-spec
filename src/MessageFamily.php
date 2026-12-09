<?php
declare(strict_types=1);

namespace Meraki\SchemaSpec;

/**
 * The three kinds of thing a language pack writes, each with its own rules for what a message may
 * hold — named as language-pack-v1.json names the lists of their keys.
 */
enum MessageFamily: string
{
	/** Wording a sentence is built from: `kind.*`, `part.*`, `list.*`, `bound.*`. Names nothing. */
	case Word = 'word';

	/** Why a value could not be read: `shape.*` and `{kind}.shape.*`. */
	case Shape = 'shapeMessage';

	/** What a check reported: every other key. */
	case Violation = 'violationMessage';

	/** The definition in language-pack-v1.json that says what a message in this family may hold. */
	public function textDefinition(): string
	{
		return match ($this) {
			self::Word => 'wordText',
			self::Shape => 'shapeText',
			self::Violation => 'violationText',
		};
	}

	/** The definition listing the variables a message in this family may name; none for a word. */
	public function variableDefinition(): ?string
	{
		return match ($this) {
			self::Word => null,
			self::Shape => 'shapeVariable',
			self::Violation => 'violationVariable',
		};
	}
}
