..  include:: /Includes.rst.txt

..  _reference-validators:

==========
Validators
==========

:Used by:
    :ref:`translations:validate <usage-validate>`

The validation logic lives in the
`composer-translation-validator <https://github.com/move-elevator/composer-translation-validator>`__
library — this extension wraps it with TYPO3-native CLI ergonomics. The
upstream documentation is the source of truth for what each validator detects
and how to configure it:

..  rst-class:: typo3-link-button

`Validator reference (upstream) <https://move-elevator.github.io/composer-translation-validator/reference/validators.html>`__

All validators live in the
``MoveElevator\ComposerTranslationValidator\Validator\`` namespace. Pass the
fully-qualified class name to ``--only`` / ``--skip`` (the table omits the
namespace prefix for brevity). Each validator name below links straight into
the corresponding section of the upstream reference.

..  list-table::
    :header-rows: 1
    :widths: 30 15 55

    * - Validator
      - Default
      - What it catches
    * - `MismatchValidator <https://move-elevator.github.io/composer-translation-validator/reference/validators.html#mismatchvalidator>`__
      - on
      - Keys that exist in the source language but not in a translation, and
        vice versa — the bread-and-butter check for keeping languages in sync.
    * - `DuplicateKeysValidator <https://move-elevator.github.io/composer-translation-validator/reference/validators.html#duplicatekeysvalidator>`__
      - on
      - Multiple ``trans-unit`` entries with the same ``id`` inside the same
        XLIFF file. Almost always a copy/paste mistake.
    * - `EmptyValuesValidator <https://move-elevator.github.io/composer-translation-validator/reference/validators.html#emptyvaluesvalidator>`__
      - on
      - ``<source>`` or ``<target>`` elements that are empty or contain only
        whitespace.
    * - `EncodingValidator <https://move-elevator.github.io/composer-translation-validator/reference/validators.html#encodingvalidator>`__
      - on
      - File-level encoding issues (BOM mismatches, invalid byte sequences,
        characters outside the declared XLIFF encoding).
    * - `HtmlTagValidator <https://move-elevator.github.io/composer-translation-validator/reference/validators.html#htmltagvalidator>`__
      - on
      - Inline-HTML drift between source and translation — a translated string
        that drops a ``<strong>`` or breaks an anchor will be flagged.
    * - `PlaceholderConsistencyValidator <https://move-elevator.github.io/composer-translation-validator/reference/validators.html#placeholderconsistencyvalidator>`__
      - on
      - Placeholder mismatches such as missing ``%s``/``%d`` or renamed
        ``{named}`` tokens across language variants.
    * - `XliffSchemaValidator <https://move-elevator.github.io/composer-translation-validator/reference/validators.html#xliffschemavalidator>`__
      - on
      - Schema compliance against the XLIFF 1.2 and 2.x specifications —
        catches malformed XML and missing required attributes.
    * - `KeyNamingConventionValidator <https://move-elevator.github.io/composer-translation-validator/reference/validators.html#keynamingconventionvalidator>`__
      - off
      - Keys that do not follow the configured naming convention
        (``snake_case``, ``camelCase``, ``kebab-case`` or ``PascalCase``).
        Opt-in, enable it with ``--only`` or ``validate.only``. Configurable
        per extension via ``Configuration/TranslationValidator.yaml``.
    * - `KeyCountValidator <https://move-elevator.github.io/composer-translation-validator/reference/validators.html#keycountvalidator>`__
      - on
      - Flags XLIFF files that grow beyond a configurable size threshold —
        useful as a smell test for over-stuffed locallang files.
    * - `KeyDepthValidator <https://move-elevator.github.io/composer-translation-validator/reference/validators.html#keydepthvalidator>`__
      - on
      - Enforces a maximum nesting depth for dot-separated keys —
        ``form.fields.address.street.label`` may be deeper than your team
        wants to maintain.
    * - `DuplicateValuesValidator <https://move-elevator.github.io/composer-translation-validator/reference/validators.html#duplicatevaluesvalidator>`__
      - off
      - Multiple keys translating to the exact same value. Opt-in because the
        signal is project-specific (sometimes deliberate, sometimes a refactor
        artefact).

Refer to the upstream
`validator reference <https://move-elevator.github.io/composer-translation-validator/reference/validators.html>`__
for per-validator configuration options and concrete output examples — the
``--format`` flag of ``translations:validate`` produces exactly the same
renderings the upstream documentation describes.


Key naming convention
=====================

The
`TYPO3 XLIFF format reference
<https://docs.typo3.org/m/typo3/reference-coreapi/main/en-us/ApiOverview/Localization/XliffFormat.html>`__
recommends **lowerCamelCase** as the default naming convention for translation
keys, so that is also the default we suggest for ``KeyNamingConventionValidator``:

..  code-block:: yaml
    :caption: EXT:my_extension/Configuration/TranslationValidator.yaml

    validate:
      validators:
        KeyNamingConventionValidator:
          convention: camelCase

The XLIFF reference explicitly allows other conventions when the key mirrors an
external identifier — typical example: keys built from database table or column
names (``fe_users.first_name``) follow ``snake_case`` instead. In that case set
``convention: snake_case`` for the affected extension. The validator is
opt-in, so it only runs when selected through ``--only`` or ``validate.only``.

Configure all validator-specific settings via the per-extension config file —
see :ref:`Configuration <configuration>`.
