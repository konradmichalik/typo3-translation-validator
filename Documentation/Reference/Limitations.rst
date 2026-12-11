..  include:: /Includes.rst.txt

..  _reference-limitations:

===========
Limitations
===========

:Applies to:
    :ref:`translations:orphans <usage-orphans>` (orphan and missing-reference
    detection)

The detector is intentionally conservative — false positives (a real key
flagged as orphan) are weighted more heavily than false negatives. The table
below lists known gaps and the recommended workaround.

..  list-table::
    :header-rows: 1
    :widths: 40 60

    * - Limitation
      - Resolution
    * - Custom scanners or runtime-injected references
      - Implement
        ``KonradMichalik\Typo3TranslationValidator\Scanner\ScannerInterface``
        and register the class with the
        ``typo3_translation_validator.scanner`` DI tag. Custom scanners can
        emit synthetic references (e.g. derived from database values) and
        join the :ref:`bundled scanners <reference-scanners>` pipeline.
    * - Bare keys resolve against the default ``locallang.xlf``
      - Bare (non-``LLL:EXT:``) keys in Fluid (``<f:translate key="x" />``) and
        JavaScript (``TYPO3.lang['x']``) are resolved against the scanned
        extension's default ``Resources/Private/Language/locallang.xlf`` by
        convention. A key that actually lives in another file (e.g.
        ``locallang_be.xlf``) or is registered at runtime from a different
        extension can therefore show up as a false orphan or false missing
        reference. Use ``orphans.suppressions`` to silence such keys, or set
        ``extensionName`` / a full ``LLL:EXT:`` path at the call site.
    * - Keys assembled at runtime from fragments
      - The scanners reconstruct keys built from **statically resolvable**
        fragments — file-scope variables, class constants and properties
        are followed across files when the surrounding parts are literals:

        *   ``Answer::TABLE_NAME . '.value_type.0'`` (class constant in TCA)
        *   ``self::LLPATH . 'name'`` (``self::``/``static::`` constant of the enclosing class)
        *   ``self::$LLL . 'name'`` (static-property prefix + literal suffix)
        *   ``$this->localLangPrefix . 'name'`` (instance property with a literal default)
        *   ``$ll = 'LLL:EXT:…:'; … $ll . 'tx_demo'`` (file-scope variable)

        A fragment that only exists at **runtime** still cannot be resolved and
        its target shows up as a false orphan:

        *   dynamic suffix —
            ``translate('validationerror_validation.' . $field->getValidation())``
        *   helper methods that prepend a fixed prefix *and* use a non-default
            language file — ``$this->getLabel('formnote.noform')`` resolving to
            ``…/locallang_db.xlf:flexform.main.formnote.noform``

        Silence the affected keys with ``orphans.suppressions`` (glob patterns
        such as ``validationerror_validation.*`` or
        ``flexform.main.formnote.*``), or emit synthetic references from a
        custom scanner when the fragments can be enumerated statically.

        The static part counts as a prefix whatever its last character
        (``'LLL:EXT:…:status_' . $status``), in ``translate()`` and configured
        helper calls (``'validation.' . $type``), in interpolated strings
        (``"type.$type"``) and before a ``%`` placeholder
        (``sprintf('LLL:EXT:…:kind.%s', $kind)``). A complete key followed by a
        runtime operand (``'LLL:EXT:…:title' . PHP_EOL``) is read the same way,
        so it is no longer checked as a reference.

        When such a dynamic construction (PHP/YAML concatenation or a Fluid
        ``{variable}``-interpolated key) shares its static prefix with a
        reported orphan, the orphan report annotates it with the construction
        site and a ready-to-use suppression pattern — no need to grep the
        source manually. This is a best-effort hint, not a suppression: the
        orphan is still reported. It is not available for JavaScript
        (``TYPO3.lang['prefix.' + var]``), which is not detected at all yet.
    * - References from extensions outside the run
      - A key is an orphan only when no *scanned* extension references it, so
        keys shared between your own extensions are handled by scanning them
        together — see :ref:`usage-orphans-cross-extension`. A reference coming
        from an extension that is not part of the run stays invisible and the
        key surfaces as a false orphan. Silence it with
        ``orphans.suppressions``.
    * - Very large source files are skipped
      - A file above 4 MB is not scanned. Reading it whole and (for PHP)
        expanding it into a syntax tree an order of magnitude larger would
        exhaust the memory limit and abort the run instead of producing a
        report. Nothing a translation reference lives in comes near that size;
        minified bundles under ``Resources/Public`` do.
    * - Labels referenced only from ``ext_conf_template.txt``
      - Extension-configuration labels are not scanned, so keys used solely
        there can surface as false orphans. Silence them with
        ``orphans.suppressions``.

False-positive handling
=======================

When the detector flags a key that is in fact referenced (for example, via a
dynamic call that the static scanners cannot resolve), use the
:ref:`per-extension configuration <configuration>` to silence it:

* ``orphans.suppressions`` — glob patterns matching translation **keys** to
  ignore
* ``orphans.ignorePaths`` — glob patterns matching **source files** whose
  references should not produce missing-reference findings

These two axes cover most legitimate false-positive cases without needing a
custom scanner.
