# schema-spec

The document format for [meraki/schema](https://github.com/merakiframework/schema): a form
schema — its fields, their configuration, and the rules between them — written as JSON so that any
implementation, in any language, rebuilds the same schema.

[`v1.json`](v1.json) is the definition, as JSON Schema (draft 2020-12). Every document names the
edition it is written to in its `$schema` key, which is also what editors use to validate and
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

From PHP, it installs as a package, and the definition is a file in it:

```
composer require --dev meraki/schema-spec
```

```php
$definition = \Composer\InstalledVersions::getInstallPath('meraki/schema-spec') . '/v1.json';
```

Anything else can read `v1.json` straight from this repository, or from the URL a document names.

## Versions

`v1.json` does not change once published. A change a v1 reader would reject is a new file,
`v2.json`, and a reader lists the editions it reads.

## Naming

Field types are kebab-cased (`credit-card`, `date-time`); conditions are snake-cased (`not_equals`,
`is_empty`). Both are the spellings meraki/schema published first.

## Licence

MIT — see [LICENSE](LICENSE).
