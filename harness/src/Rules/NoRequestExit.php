<?php

declare(strict_types=1);

namespace Harness\Rules;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Name;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/** WM-001 prevents request code from terminating a persistent worker. @implements Rule<Expr> */
final readonly class NoRequestExit implements Rule
{
    /** @param list<string> $directories Absolute paths before slash normalization. */
    public function __construct(private array $directories)
    {
    }

    /** @return class-string<Expr> */
    public function getNodeType(): string
    {
        return Expr::class;
    }

    /** Match both parser representations of exit and die. */
    public function processNode(Node $node, Scope $scope): array
    {
        $exitCall = $node instanceof Expr\FuncCall
            && $node->name instanceof Name
            && in_array(strtolower($node->name->toString()), ['exit', 'die'], true);
        if (!$node instanceof Expr\Exit_ && !$exitCall) {
            return [];
        }

        $file = str_replace('\\', '/', $scope->getFile());
        foreach ($this->directories as $directory) {
            $prefix = rtrim(str_replace('\\', '/', $directory), '/') . '/';
            if (str_starts_with($file, $prefix)) {
                return [RuleErrorBuilder::message('WM-001: Request code must not call exit or die.')
                    ->identifier('harness.webman.noExit')->build()];
            }
        }
        return [];
    }
}
