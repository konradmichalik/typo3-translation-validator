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

namespace KonradMichalik\Typo3TranslationValidator\Scanner;

use PhpParser\{Error, NodeFinder, ParserFactory};
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\ClassLike;

/**
 * ClassConstantIndex.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class ClassConstantIndex
{
    /** @var array<string, string> ``ShortClassName::CONST_NAME`` → literal value */
    private array $map = [];

    /** @var array<string, string> ``ShortClassName::$propertyName`` → literal value */
    private array $staticProperties = [];

    public function addSource(string $php): void
    {
        try {
            $ast = (new ParserFactory())->createForHostVersion()->parse($php);
        } catch (Error) {
            return;
        }

        if (null === $ast) {
            return;
        }

        foreach ((new NodeFinder())->findInstanceOf($ast, ClassLike::class) as $classLike) {
            $this->indexClassLike($classLike);
        }
    }

    public function lookup(string $shortClassName, string $constName): ?string
    {
        return $this->map[$shortClassName.'::'.$constName] ?? null;
    }

    public function lookupStaticProperty(string $shortClassName, string $propertyName): ?string
    {
        return $this->staticProperties[$shortClassName.'::$'.$propertyName] ?? null;
    }

    public function isEmpty(): bool
    {
        return [] === $this->map && [] === $this->staticProperties;
    }

    private function indexClassLike(ClassLike $classLike): void
    {
        if (!$classLike->name instanceof Identifier) {
            return;
        }
        $shortName = $classLike->name->toString();
        $this->indexConstants($shortName, $classLike);
        $this->indexStaticProperties($shortName, $classLike);
    }

    private function indexConstants(string $shortName, ClassLike $classLike): void
    {
        foreach ($classLike->getConstants() as $classConst) {
            foreach ($classConst->consts as $const) {
                if ($const->value instanceof String_) {
                    $this->map[$shortName.'::'.$const->name->toString()] = $const->value->value;
                }
            }
        }
    }

    private function indexStaticProperties(string $shortName, ClassLike $classLike): void
    {
        foreach ($classLike->getProperties() as $property) {
            if (!$property->isStatic()) {
                continue;
            }
            foreach ($property->props as $prop) {
                if ($prop->default instanceof String_) {
                    $this->staticProperties[$shortName.'::$'.$prop->name->toString()] = $prop->default->value;
                }
            }
        }
    }
}
