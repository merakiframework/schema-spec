# schema-spec

The document formats for [meraki/schema](https://github.com/merakiframework/schema), defined as
JSON Schema (draft 2020-12) and shared by every implementation:

| File | Document | Written by | Read by |
| --- | --- | --- | --- |
| [`v1.json`](v1.json) | **A definition**: a form schema — its fields, their configuration, the rules between them | an author's code, once | any implementation, to rebuild the same schema |
| [`resolution-v1.json`](resolution-v1.json) | **A resolution**: what a schema made of one request — each field as the rules left it, what was given, every verdict, the messages | an implementation, per request | a UI in any language, to draw the form |

The rest of this page is about definitions until [the resolution document](#the-resolution-document).

Every document names the edition it is written to in its `$schema` key, which is also what editors use to validate and
complete it:

```json
{
    "$schema": "https://raw.githubusercontent.com/merakiframework/schema-spec/main/v1.json",
    "name": "booking",
    "timeZone": "Australia/Sydney",
    "fields": [
        {"type": "text", "name": "username", "minLength": 3},
        {"type": "slot", "name": "appointment", "source": "consultations", "slotType": "date-time"}
    ],
    "rules": []
}
```

## What a document carries

**Configuration, and nothing else.**

- **Not baselines.** A field writes what was configured, never what its type already is. A
  password field nobody configured writes no minimum length; the 8-character floor belongs to the
  implementation, so raising it reaches every stored document.
- **Not the application's objects.** A slot field names its source by id; the reader is handed
  the source. The clock a schema judges *now* against is the reader's too.
- **The time zone, always.** Which day it is belongs to the schema: a card is good through the
  last day of its expiry month *where the schema is*. Named as the IANA database names the
  region, never as an offset.
- **Not wording.** Messages come from language packs, keyed by the constraint names a field
  reports.

## What a reader must do

- **Refuse what it does not recognise** — a version, a field type, a key, a condition, an
  outcome. Nothing is skipped and nothing is guessed: a skipped field is a form validated with a
  field missing from it.
- **Rebuild through configuration.** A field is built and configured the way code would build
  it, so a document cannot describe a field that code could not.

## Using it

From PHP, it installs as a package, and both definitions are files in it:

```
composer require --dev meraki/schema-spec
```

```php
$definition = \Composer\InstalledVersions::getInstallPath('meraki/schema-spec') . '/v1.json';
$resolution = \Composer\InstalledVersions::getInstallPath('meraki/schema-spec') . '/resolution-v1.json';
```

Anything else can read either file straight from this repository, or from the URL a document
names. `resolution-v1.json` refers to `v1.json` for the field format, by relative URL, so a
validator needs both.

## The resolution document

A UI should never have to rebuild the validator. A resolution gives it everything it draws from,
already worked out by an implementation that can validate:

```json
{
    "$schema": "https://raw.githubusercontent.com/merakiframework/schema-spec/main/resolution-v1.json",
    "definition": {"name": "booking", "timeZone": "Australia/Sydney", "fingerprint": "sha256:…"},
    "locale": "en",
    "evaluatedAt": "2026-12-06T01:00:00Z",
    "status": "failed",
    "fields": [
        {
            "field": {"type": "password", "name": "secret"},
            "given": null,
            "source": "submitted",
            "status": "failed",
            "shape": "passed",
            "constraints": [{"name": "minLength", "status": "failed", "bound": 8}],
            "messages": ["Choose a passphrase of at least 8 characters."],
            "alteredByRule": false,
            "strength": null
        }
    ]
}
```

- **Each field as the rules left it.** `field` is in the definition format, so whatever reads one
  document reads the other's fields. A UI draws it as written and never applies a rule.
- **Every constraint, with its limit.** Pending ones included, so the blank form — every field and
  constraint `pending` — carries `minlength` and the rest. Baselines arrive this way, which is why
  a definition never has to carry them.
- **Messages already worded**, in the language named by `locale`. A field made of parts groups them
  as `{"whole": […], "parts": {…}}`; any other field gives a list. The name, part and bound are on
  each constraint for a UI that prefers its own wording.
- **No secrets.** A password's `given` is always `null`; a card's number and security code are left
  out. A resolution can be logged or cached without becoming a place secrets live.
- **A password's strength, as a tier.** A password's entry adds `strength`: the most demanding of
  the definition's `minStrength` tiers its secret reached, from `weak` to `cryptographic`, for a
  strength meter. `null` when there is no tier to report — nothing was measured, or the secret fell
  below `weak`; the `shape` tells which. The tier rather than a number, because an estimator's
  number is its own scale and another implementation could not reproduce it.
- **Field-specific extras are tied to their type.** A collection's entry adds `items`, a password's
  adds `strength`, and no other entry may carry either.
- **How present each part was.** An address, card, money, phone number or file entry adds `parts`,
  each part's name with `required`, `optional` or `ignored` on this request. A form leaves out an
  ignored part (it was discarded if sent) and marks a required one. A part is `null` while it
  depends on a country nobody has chosen yet, and is drawn if any allowed country uses it.
- **Half a value is not a value.** Money without an amount, a card without a number: the shape is
  `incomplete`, every constraint is skipped, and `missingParts` names each part that did not
  arrive — `["amount"]` — for a form to mark, with its sentence under `messages.parts`. It fails
  an optional field too, because something was sent. A part that arrived and could not be read is
  not missing: the shape is `unreadable`, as for any value that cannot be read.
- **The definition is named, not repeated.** `fingerprint` is `sha256:` and the hex SHA-256 of the
  definition document in [RFC 8785](https://www.rfc-editor.org/rfc/rfc8785) canonical form (keys
  sorted by UTF-16 code units, no whitespace, numbers as ECMAScript writes them). A UI that stored
  the definition hashes it the same way to know an answer belongs to it.

Nothing reads a resolution back into a schema.

## Versions

A published file does not change in a way its readers would reject. A change a v1 reader would
reject is a new file — `v2.json`, `resolution-v2.json` — and a reader lists the editions it reads.
The two formats are versioned apart.

## Naming

Field types are kebab-cased (`credit-card`, `date-time`); conditions are snake-cased (`not_equals`,
`is_empty`). Both are the spellings meraki/schema published first.

## Licence

MIT — see [LICENSE](LICENSE).
