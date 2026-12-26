<?php

declare(strict_types=1);

namespace voku\PhpDocFixer\Manual\Rule;

use PhpParser\Error;
use PhpParser\Node;
use PhpParser\NodeFinder;
use PhpParser\Parser;
use PhpParser\ParserFactory;
use voku\PhpDocFixer\Manual\Finding;
use voku\PhpDocFixer\Manual\Source\PhpSources;
use voku\PhpDocFixer\Manual\Source\Signature;
use voku\PhpDocFixer\Manual\Xml\Edit;
use voku\PhpDocFixer\Manual\Xml\Element;
use voku\PhpDocFixer\Manual\Xml\Page;

/**
 * Finds examples that can not work, and outputs with messages that PHP 8 does not have any more.
 *
 * The examples are only parsed, never executed: they delete files, open connections and so on.
 */
final class ExampleRule implements Rule
{
    public const TOPIC_CODE = 'examples';

    public const TOPIC_OUTPUT = 'example-outputs';

    /**
     * Since PHP 8.0 these are warnings with another text.
     */
    private const NEW_MESSAGES = [
        '/\bNotice(:\s+)Undefined offset: ?(-?\d+)/'             => 'Warning$1Undefined array key $2',
        '/\bNotice(:\s+)Undefined index: ?([^\s"\']+)(?= in )/'  => 'Warning$1Undefined array key "$2"',
        '/\bNotice(:\s+)Undefined variable: ?(\w+)/'             => 'Warning$1Undefined variable $$2',
    ];

    /**
     * The new text of these messages depends on the function.
     */
    private const OLD_MESSAGES = '/Undefined (?:offset|index|variable): ?\S+|expects parameter \d+ to be|expects (?:exactly|at least|at most) \d+ parameters?, \d+ given'
        . '|Argument \d+ passed to \S+ must|must be an instance of [\w\\\\]+, |must be of the type |Parameter \d+ to \S+ expected to be a reference/';

    private readonly Parser $parser;

    private readonly NodeFinder $finder;

    public function __construct()
    {
        $this->parser = (new ParserFactory())->createForNewestSupportedVersion();
        $this->finder = new NodeFinder();
    }

    public static function topics(): array
    {
        return [
            self::TOPIC_CODE   => 'examples that can not work',
            self::TOPIC_OUTPUT => 'outputs that are only correct for old PHP versions',
        ];
    }

    public function check(Page $page, PhpSources $sources): array
    {
        // the migration guides show on purpose what an old version did
        if (\str_contains($page->file, 'appendices/migration')) {
            return [];
        }

        $findings = [];
        foreach ($page->findAll('programlisting') as $listing) {
            if (($listing->attributes['role'] ?? '') === 'php') {
                \array_push($findings, ...$this->checkCode($page, $listing, $sources));
            }
        }

        foreach ($page->findAll('screen') as $screen) {
            \array_push($findings, ...$this->checkOutput($page, $screen));
        }

        return $findings;
    }

    /**
     * @return array<int, Finding>
     */
    private function checkCode(Page $page, Element $listing, PhpSources $sources): array
    {
        // "]]>" in the code is written as "]]]]><![CDATA[>"
        $inner = $page->inner($listing);
        if (\preg_match('/<!\[CDATA\[\s*(<\?.*?)\]\]>\s*$/s', $inner, $match, \PREG_OFFSET_CAPTURE) !== 1) {
            return [];
        }

        $code = \str_replace(']]><![CDATA[', '', $match[1][0]);
        $firstLine = $page->line($listing->innerStart + (int) $match[1][1]);
        $example = $this->findExample($page, $listing);

        try {
            $nodes = (array) $this->parser->parse($code);
        } catch (Error $error) {
            // some examples show code that is not allowed
            return \preg_match('/syntax error|parse error|fatal error|invalid|not (?:work|allowed|valid|possible)|\.\.\.|…/i', $example) === 1 ? [] : [
                $this->createFinding($page, $firstLine + \max(1, $error->getStartLine()) - 1, 'PHP code', $error->getRawMessage()),
            ];
        }

        // these examples show the error
        if (\preg_match('/\b(?:TypeError|ArgumentCountError|Fatal error|Uncaught)\b/', $example) === 1) {
            return [];
        }

        $findings = [];
        foreach ($this->findCalls($nodes) as [$name, $call]) {
            foreach ($this->checkCall($call, $sources->findSignatures($name)) as $message) {
                $findings[] = $this->createFinding($page, $firstLine + $call->getStartLine() - 1, $name . '()', $message);
            }
        }

        return $findings;
    }

    /**
     * @param array<int, Node> $nodes
     *
     * @return array<int, array{0: string, 1: Node\Expr\CallLike}>
     */
    private function findCalls(array $nodes): array
    {
        $ownNames = [];
        foreach ($this->finder->find($nodes, static fn (Node $node): bool => $node instanceof Node\Stmt\Function_ || $node instanceof Node\Stmt\ClassLike) as $node) {
            /** @var Node\Stmt\Function_|Node\Stmt\ClassLike $node */
            $ownNames[\strtolower((string) $node->name)] = true;
        }

        $classes = $this->findClassesOfVariables($nodes);
        $calls = [];
        foreach ($this->finder->findInstanceOf($nodes, Node\Expr\CallLike::class) as $call) {
            /** @var Node\Expr\CallLike $call */
            $class = $method = null;
            if ($call instanceof Node\Expr\FuncCall && $call->name instanceof Node\Name) {
                $class = $call->name->toString();
            } elseif ($call instanceof Node\Expr\New_ && $call->class instanceof Node\Name) {
                $class = $call->class->toString();
                $method = '__construct';
            } elseif ($call instanceof Node\Expr\StaticCall && $call->class instanceof Node\Name && $call->name instanceof Node\Identifier) {
                $class = $call->class->toString();
                $method = $call->name->toString();
            } elseif ($call instanceof Node\Expr\MethodCall && $call->var instanceof Node\Expr\Variable && \is_string($call->var->name) && $call->name instanceof Node\Identifier) {
                $class = $classes[$call->var->name] ?? null;
                $method = $call->name->toString();
            }

            if ($class !== null && !isset($ownNames[\strtolower($class)]) && !$call->isFirstClassCallable()) {
                $calls[] = [$class . ($method === null ? '' : '::' . $method), $call];
            }
        }

        return $calls;
    }

    /**
     * @param array<int, Node> $nodes
     *
     * @return array<string, string|null> Null if a variable is also used for something else.
     */
    private function findClassesOfVariables(array $nodes): array
    {
        $classes = [];
        foreach ($this->finder->findInstanceOf($nodes, Node\Expr\Assign::class) as $assign) {
            /** @var Node\Expr\Assign $assign */
            if (!$assign->var instanceof Node\Expr\Variable || !\is_string($assign->var->name)) {
                continue;
            }

            $class = $assign->expr instanceof Node\Expr\New_ && $assign->expr->class instanceof Node\Name ? $assign->expr->class->toString() : null;
            $name = $assign->var->name;
            $classes[$name] = !\array_key_exists($name, $classes) || $classes[$name] === $class ? $class : null;
        }

        return $classes;
    }

    /**
     * @param array<int, Signature> $signatures
     *
     * @return array<int, string> Only what is wrong in all versions.
     */
    private function checkCall(Node\Expr\CallLike $call, array $signatures): array
    {
        $messages = null;
        foreach ($signatures as $signature) {
            $found = $this->checkArguments($call, $signature);
            $messages = $messages === null ? $found : \array_intersect($messages, $found);
        }

        return \array_values($messages ?? []);
    }

    /**
     * @return array<int, string>
     */
    private function checkArguments(Node\Expr\CallLike $call, Signature $signature): array
    {
        $messages = [];
        $arguments = $call->getRawArgs();
        $parameters = \array_values($signature->parameters);
        $given = [];
        foreach ($arguments as $position => $argument) {
            // "...$arguments" can be anything, and "?" is a placeholder for a partial application
            if (!$argument instanceof Node\Arg || $argument->unpack) {
                return [];
            }

            $parameter = $argument->name === null ? ($parameters[$position] ?? null) : ($signature->parameters[$argument->name->toString()] ?? null);
            if ($parameter === null) {
                if (!$signature->isVariadic()) {
                    $messages[] = $argument->name === null
                        ? 'expects at most ' . \count($parameters) . ' argument(s), ' . \count($arguments) . ' given'
                        : 'there is no parameter $' . $argument->name->toString();
                }

                continue;
            }

            $given[$parameter->name] = true;
            $value = $argument->value;
            if ($parameter->byReference && !$parameter->prefersReference && $this->isValue($value)) {
                $messages[] = '$' . $parameter->name . ' is passed by reference, so it needs a variable';
            }

            if (
                $value instanceof Node\Expr\ConstFetch
                && $value->name->toLowerString() === 'null'
                && !$parameter->variadic
                && $parameter->isNative
                && \array_intersect(['null', 'mixed'], $parameter->types) === []
            ) {
                $messages[] = '$' . $parameter->name . ' does not accept null, only ' . \implode('|', $parameter->types);
            }
        }

        foreach ($parameters as $parameter) {
            if (!$parameter->isOptional() && !$parameter->variadic && !isset($given[$parameter->name])) {
                $messages[] = 'the argument for $' . $parameter->name . ' is missing';
            }
        }

        return \array_values(\array_unique($messages));
    }

    /**
     * The result of a function only leads to a notice.
     */
    private function isValue(Node\Expr $value): bool
    {
        return $value instanceof Node\Scalar || $value instanceof Node\Expr\Array_ || $value instanceof Node\Expr\Assign || $value instanceof Node\Expr\ConstFetch;
    }

    /**
     * @return array<int, Finding>
     */
    private function checkOutput(Page $page, Element $screen): array
    {
        $output = $page->inner($screen);
        if (\preg_match(self::OLD_MESSAGES, $output, $match, \PREG_OFFSET_CAPTURE) !== 1) {
            return [];
        }

        $start = ($screen->closest('example', 'informalexample') ?? $screen->parent)->start ?? 0;
        $before = \substr($page->content, $start, $screen->start - $start);
        $label = \preg_match_all('/&example\.outputs[\w.]*;/', $before, $labels) > 0 ? \end($labels[0]) : '';
        if (\preg_match('/outputs\.[57]/', $label) === 1 || \preg_match('/PHP [57]\b/', $this->findExample($page, $screen)) === 1) {
            return [];
        }

        $new = (string) \preg_replace(\array_keys(self::NEW_MESSAGES), \array_values(self::NEW_MESSAGES), $output);

        return [
            new Finding(
                self::TOPIC_OUTPUT,
                $page->file,
                $page->line($screen->innerStart + (int) $match[0][1]),
                'output',
                'PHP 8 has another text for "' . $match[0][0] . '"',
                \preg_match(self::OLD_MESSAGES, $new) === 1 ? [] : [new Edit($screen->innerStart, \strlen($output), $new)]
            ),
        ];
    }

    private function findExample(Page $page, Element $element): string
    {
        return $page->inner($element->closest('example', 'informalexample') ?? $element);
    }

    private function createFinding(Page $page, int $line, string $subject, string $message): Finding
    {
        return new Finding(self::TOPIC_CODE, $page->file, $line, $subject, $message);
    }
}
