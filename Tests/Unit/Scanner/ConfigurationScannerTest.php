<?php

declare(strict_types=1);

/*
 * This file is part of the "typo3_translation_validator" TYPO3 CMS extension.
 *
 * (c) 2026 Konrad Michalik <hej@konradmichalik.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace KonradMichalik\Typo3TranslationValidator\Tests\Unit\Scanner;

use KonradMichalik\Typo3TranslationValidator\Resolver\{DomainResolver, ReferenceNormalizer};
use KonradMichalik\Typo3TranslationValidator\Result\ReferenceOccurrence;
use KonradMichalik\Typo3TranslationValidator\Scanner\{AstTranslationExtractor, ConfigurationScanner};
use KonradMichalik\Typo3TranslationValidator\Service\ExtensionPathResolver;
use PHPUnit\Framework\TestCase;

use function dirname;

/**
 * ConfigurationScannerTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class ConfigurationScannerTest extends TestCase
{
    private string $extPath;
    private ConfigurationScanner $scanner;

    protected function setUp(): void
    {
        $this->extPath = sys_get_temp_dir().'/translation-validator-config-'.bin2hex(random_bytes(8));
        mkdir($this->extPath.'/Configuration', 0o775, true);
        $this->scanner = new ConfigurationScanner(new AstTranslationExtractor(new ReferenceNormalizer()), new DomainResolver(new ExtensionPathResolver()));
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->extPath);
    }

    public function testReturnsEmptyListWhenNoScannableFilesExist(): void
    {
        self::assertSame([], $this->scanner->scan('my_ext', $this->extPath));
    }

    public function testCollectsReferencesFromBackendModulesPhp(): void
    {
        $this->writeFile('Configuration/Backend/Modules.php', <<<'PHP'
<?php
return [
    'web_translations' => [
        'parent' => 'web',
        'access' => 'user',
        'labels' => 'LLL:EXT:my_ext/Resources/Private/Language/locallang_mod.xlf:mlang_tabs_tab',
    ],
];
PHP);

        $occurrences = $this->scanner->scan('my_ext', $this->extPath);

        self::assertCount(1, $occurrences);
        self::assertSame(
            'LLL:EXT:my_ext/Resources/Private/Language/locallang_mod.xlf:mlang_tabs_tab',
            $occurrences[0]->key,
        );
        self::assertSame('Configuration/Backend/Modules.php', $occurrences[0]->file);
        self::assertSame(6, $occurrences[0]->line);
    }

    public function testEmitsConventionalKeysForAWholeFileModuleLabelReference(): void
    {
        $this->writeFile('Configuration/Backend/Modules.php', <<<'PHP'
<?php
return [
    'web_news' => [
        'labels' => 'LLL:EXT:my_ext/Resources/Private/Language/locallang_mod.xlf',
    ],
];
PHP);

        $occurrences = $this->scanner->scan('my_ext', $this->extPath);

        $base = 'LLL:EXT:my_ext/Resources/Private/Language/locallang_mod.xlf:';
        self::assertSame(
            [$base.'mlang_tabs_tab', $base.'mlang_labels_tabdescr', $base.'mlang_labels_tablabel'],
            array_map(static fn ($occurrence) => $occurrence->key, $occurrences),
        );
        self::assertSame(4, $occurrences[0]->line);
        foreach ($occurrences as $occurrence) {
            self::assertTrue($occurrence->hasDefault, 'a module needs only some of the keys, so none may be reported missing');
        }
    }

    public function testEmitsConventionalKeysForADomainModuleLabelReference(): void
    {
        mkdir($this->extPath.'/Resources/Private/Language/Modules', 0o775, true);
        touch($this->extPath.'/Resources/Private/Language/Modules/news.xlf');
        $this->writeFile('Configuration/Backend/Modules.php', <<<'PHP'
<?php
return [
    'web_news' => [
        'labels' => 'my_ext.modules.news',
    ],
];
PHP);

        $keys = array_map(static fn ($occurrence) => $occurrence->key, $this->scanner->scan('my_ext', $this->extPath));

        $base = 'LLL:EXT:my_ext/Resources/Private/Language/Modules/news.xlf:';
        self::assertSame([$base.'title', $base.'description', $base.'short_description'], $keys);
    }

    public function testModuleLabelsThatAreNotAWholeFileOrDomainEmitNothingExtra(): void
    {
        $this->writeFile('Configuration/Backend/Modules.php', <<<'PHP'
<?php
return [
    'a' => ['labels' => 'LLL:EXT:my_ext/Resources/Private/Language/locallang_mod.xlf:mlang_tabs_tab'],
    'b' => ['labels' => ['title' => 'LLL:EXT:my_ext/Resources/Private/Language/locallang_mod.xlf:b.title']],
    'c' => ['labels' => 'not a domain'],
];
PHP);

        $keys = array_map(static fn ($occurrence) => $occurrence->key, $this->scanner->scan('my_ext', $this->extPath));

        $base = 'LLL:EXT:my_ext/Resources/Private/Language/locallang_mod.xlf:';
        self::assertSame([$base.'mlang_tabs_tab', $base.'b.title'], $keys);
    }

    public function testModuleLabelsInDoubleQuotesAreRecognised(): void
    {
        $this->writeFile('Configuration/Backend/Modules.php', <<<'PHP'
<?php
return ['a' => ["labels" => "LLL:EXT:my_ext/Resources/Private/Language/locallang_mod.xlf"]];
PHP);

        self::assertCount(3, $this->scanner->scan('my_ext', $this->extPath));
    }

    public function testModuleLabelsOutsideBackendModulesPhpAreIgnored(): void
    {
        $this->writeFile('Configuration/Other.php', <<<'PHP'
<?php
return ['labels' => 'LLL:EXT:my_ext/Resources/Private/Language/locallang_mod.xlf'];
PHP);

        self::assertSame([], $this->scanner->scan('my_ext', $this->extPath));
    }

    public function testCollectsReferencesFromServicesYaml(): void
    {
        $this->writeFile('Configuration/Services.yaml', <<<'YAML'
services:
  My\Vendor\Widget\StatusWidget:
    arguments:
      $configuration:
        title: 'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:widgets.status.title'
        description: 'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:widgets.status.description'
YAML);

        $occurrences = $this->scanner->scan('my_ext', $this->extPath);

        $keys = array_map(static fn (ReferenceOccurrence $o) => $o->key, $occurrences);
        sort($keys);
        self::assertSame(
            [
                'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:widgets.status.description',
                'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:widgets.status.title',
            ],
            $keys,
        );
        self::assertSame('Configuration/Services.yaml', $occurrences[0]->file);
    }

    public function testCollectsReferencesFromExtLocalconfAndExtTables(): void
    {
        $this->writeFile('ext_localconf.php', <<<'PHP'
<?php
defined('TYPO3') or die;
$GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['my_ext']['title']
    = 'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:from_ext_localconf';
PHP);
        $this->writeFile('ext_tables.php', <<<'PHP'
<?php
defined('TYPO3') or die;
$GLOBALS['TBE_MODULES_EXT']['my_ext']['label']
    = 'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:from_ext_tables';
PHP);

        $occurrences = $this->scanner->scan('my_ext', $this->extPath);

        $files = array_map(static fn (ReferenceOccurrence $o) => $o->file, $occurrences);
        sort($files);
        self::assertSame(['ext_localconf.php', 'ext_tables.php'], $files);
    }

    public function testSkipsConfigurationTcaSubdir(): void
    {
        // TCA is owned by TcaScanner — avoid double-emitting the same reference.
        $this->writeFile('Configuration/TCA/Overrides/tt_content.php', <<<'PHP'
<?php
return ['label' => 'LLL:EXT:my_ext/Resources/Private/Language/locallang_db.xlf:should_not_appear'];
PHP);

        self::assertSame([], $this->scanner->scan('my_ext', $this->extPath));
    }

    public function testCollectsReferencesFromNestedConfigurationSubdirs(): void
    {
        $this->writeFile('Configuration/Backend/DashboardPresets.php', <<<'PHP'
<?php
return [
    'preset-a' => [
        'title' => 'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:preset.title',
    ],
];
PHP);
        $this->writeFile('Configuration/Yaml/Form/Custom.yaml', <<<'YAML'
identifier: custom
label: 'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:form.custom'
YAML);

        $occurrences = $this->scanner->scan('my_ext', $this->extPath);

        self::assertCount(2, $occurrences);
    }

    public function testSkipsBarePrefixArtifactsButResolvesPhpConcats(): void
    {
        // A bare `LLL:EXT:…:` prefix (no key) must never be emitted. A PHP concat with a
        // statically-resolvable prefix (file-scope variable or class constant) IS resolved —
        // consistent with PhpScanner. YAML has no concat resolution, so only its literal key remains.
        $this->writeFile('Configuration/Backend/Modules.php', <<<'PHP'
<?php
$ll = 'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:';
return ['title' => $ll . 'real_key'];
PHP);
        $this->writeFile('Configuration/Services.yaml', <<<'YAML'
service:
  prefix: 'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:'
  title:  'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:real'
YAML);

        $occurrences = $this->scanner->scan('my_ext', $this->extPath);

        $keys = array_map(static fn (ReferenceOccurrence $o) => $o->key, $occurrences);
        sort($keys);
        self::assertSame([
            'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:real',
            'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:real_key',
        ], $keys);
    }

    public function testCollectsStaticHelperCallsFromConfigurationServicesPhp(): void
    {
        // Real-world v14 pattern: Dashboard widgets registered in Configuration/Services.php
        // use a custom static helper like TranslateUtility::getLll('key') instead of inline LLL strings.
        $this->writeFile('Configuration/TranslationValidator.yaml', "orphans:\n  translationHelperMethods:\n    - getLll\n");
        $this->writeFile('Configuration/Services.php', <<<'PHP'
<?php
use My\Vendor\Utility\TranslateUtility;
return static function ($container) {
    $container['widget.title'] = TranslateUtility::getLll('widget.contentPlanner.title');
    $container['widget.desc']  = TranslateUtility::getLll('widget.contentPlanner.description');
};
PHP);

        $keys = array_map(static fn (ReferenceOccurrence $o) => $o->key, $this->scanner->scan('my_ext', $this->extPath));
        sort($keys);
        self::assertSame(
            [
                'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:widget.contentPlanner.description',
                'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:widget.contentPlanner.title',
            ],
            $keys,
        );
    }

    public function testResolvesClassConstantConcatLllInServicesPhp(): void
    {
        // Real-world v14 pattern: Configuration/Services.php registers dashboard widgets
        // with LLL refs built as 'LLL:EXT:' . Configuration::EXT_KEY . '/…:key'.
        $this->writeFile('Classes/Configuration.php', <<<'PHP'
<?php
namespace My\Ext;
final class Configuration
{
    public const EXT_KEY = 'my_ext';
}
PHP);
        $this->writeFile('Configuration/Services.php', <<<'PHP'
<?php
use My\Ext\Configuration;
return static function ($services) {
    $services->set('dashboard.widget.configurable')
        ->arg('$title', 'LLL:EXT:' . Configuration::EXT_KEY . '/Resources/Private/Language/locallang.xlf:widgets.configurable.title');
};
PHP);

        $keys = array_map(static fn (ReferenceOccurrence $o) => $o->key, $this->scanner->scan('my_ext', $this->extPath));

        self::assertContains(
            'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:widgets.configurable.title',
            $keys,
        );
    }

    public function testDirectLllLiteralsStillCollectedAlongsideHelpers(): void
    {
        // Backward-compat: file mixing direct LLL refs and static helpers
        // — both must be reported, no double-counting.
        $this->writeFile('Configuration/TranslationValidator.yaml', "orphans:\n  translationHelperMethods:\n    - getLll\n");
        $this->writeFile('Configuration/Backend/Modules.php', <<<'PHP'
<?php
return [
    'web_translations' => [
        'labels' => 'LLL:EXT:my_ext/Resources/Private/Language/locallang_mod.xlf:label.module',
        'title'  => \My\Ext\TranslateUtility::getLll('label.module'),
    ],
];
PHP);

        $keys = array_map(static fn (ReferenceOccurrence $o) => $o->key, $this->scanner->scan('my_ext', $this->extPath));
        sort($keys);
        self::assertSame(
            [
                'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:label.module',
                'LLL:EXT:my_ext/Resources/Private/Language/locallang_mod.xlf:label.module',
            ],
            $keys,
        );
    }

    public function testHandlesYmlExtensionAsWellAsYaml(): void
    {
        $this->writeFile('Configuration/Sets/MySet/config.yml', <<<'YAML'
label: 'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:set.label'
YAML);

        $occurrences = $this->scanner->scan('my_ext', $this->extPath);

        self::assertCount(1, $occurrences);
        self::assertSame('Configuration/Sets/MySet/config.yml', $occurrences[0]->file);
    }

    private function writeFile(string $relativePath, string $content): void
    {
        $absolute = $this->extPath.'/'.$relativePath;
        $dir = dirname($absolute);
        if (!is_dir($dir)) {
            mkdir($dir, 0o775, true);
        }
        file_put_contents($absolute, $content);
    }

    private function removeDirectory(string $path): void
    {
        if (!is_dir($path)) {
            return;
        }

        $items = scandir($path);
        if (false === $items) {
            return;
        }

        foreach ($items as $item) {
            if ('.' === $item || '..' === $item) {
                continue;
            }

            $full = $path.'/'.$item;
            if (is_dir($full)) {
                $this->removeDirectory($full);
            } else {
                unlink($full);
            }
        }

        rmdir($path);
    }
}
