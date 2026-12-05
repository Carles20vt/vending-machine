<?php

declare(strict_types=1);

/**
 * Checks src/ against the Control flow rules of docs/conventions.md that a
 * parser can see: one level of nesting per function (rule 3), no `else` or
 * `elseif` (rule 4) and no unnamed compound condition in an `if` (rule 5).
 *
 * Run on demand, not in `make qa`: `php tools/control-flow-scan.php`.
 * Exit code 0 when nothing breaks the rules, 1 otherwise.
 */

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Stmt;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;

require dirname(__DIR__) . '/vendor/autoload.php';

final readonly class ControlFlowScan
{
    private const int MAXIMUM_NESTING = 1;

    public function __construct(private NodeFinder $finder = new NodeFinder()) {}

    /**
     * @param array<Node> $ast
     *
     * @return list<string> one line per function that breaks a rule
     */
    public function breachesIn(array $ast, string $file): array
    {
        $breaches = [];
        foreach ($this->finder->findInstanceOf($ast, FunctionLike::class) as $function) {
            $breaches = [...$breaches, ...$this->breachesOf($function, $file)];
        }

        return $breaches;
    }

    /**
     * @param array<Node> $ast
     */
    public function functionCountIn(array $ast): int
    {
        return count($this->finder->findInstanceOf($ast, FunctionLike::class));
    }

    /**
     * @return list<string>
     */
    private function breachesOf(FunctionLike $function, string $file): array
    {
        $statements = $function->getStmts() ?? [];
        $where = sprintf('%s:%d', $file, $function->getStartLine());
        $nesting = self::nestingOf($statements);
        $elses = $this->finder->find($statements, static fn(Node $node): bool => $node instanceof Stmt\Else_ || $node instanceof Stmt\ElseIf_);
        $unnamedConditions = $this->finder->find($statements, self::hasUnnamedCompoundCondition(...));

        return array_values(array_filter([
            $nesting > self::MAXIMUM_NESTING ? sprintf('%s nests %d levels', $where, $nesting) : null,
            [] !== $elses ? sprintf('%s has %d else or elseif', $where, count($elses)) : null,
            ...array_map(
                static fn(Node $if): string => sprintf('%s:%d compound condition without a name', $file, $if->getStartLine()),
                $unnamedConditions,
            ),
        ]));
    }

    /**
     * @param array<Node> $statements
     */
    private static function nestingOf(array $statements): int
    {
        $deepest = 0;
        foreach ($statements as $statement) {
            $deepest = max($deepest, self::nestingOfStatement($statement));
        }

        return $deepest;
    }

    private static function nestingOfStatement(Node $statement): int
    {
        return match (true) {
            self::isGuard($statement) => 0,
            self::isTryThatOnlyTranslates($statement) => self::nestingOf($statement->stmts),
            default => self::levelOf($statement) + self::deepestOf(self::blocksOf($statement)),
        };
    }

    private static function levelOf(Node $statement): int
    {
        $isLevel = $statement instanceof Stmt\For_ || $statement instanceof Stmt\Foreach_
            || $statement instanceof Stmt\While_ || $statement instanceof Stmt\Do_
            || $statement instanceof Stmt\If_ || $statement instanceof Stmt\Switch_
            || $statement instanceof Stmt\TryCatch;

        return $isLevel ? 1 : 0;
    }

    /**
     * @param array<array<Node>> $blocks
     */
    private static function deepestOf(array $blocks): int
    {
        return [] === $blocks ? 0 : max(array_map(self::nestingOf(...), $blocks));
    }

    /**
     * @return array<array<Node>>
     */
    private static function blocksOf(Node $statement): array
    {
        return match (true) {
            $statement instanceof Stmt\For_, $statement instanceof Stmt\Foreach_,
            $statement instanceof Stmt\While_, $statement instanceof Stmt\Do_ => [$statement->stmts],
            $statement instanceof Stmt\If_ => [
                $statement->stmts,
                ...array_map(static fn(Stmt\ElseIf_ $elseIf): array => $elseIf->stmts, $statement->elseifs),
                $statement->else->stmts ?? [],
            ],
            $statement instanceof Stmt\Switch_ => array_map(static fn(Stmt\Case_ $case): array => $case->stmts, $statement->cases),
            $statement instanceof Stmt\TryCatch => [
                $statement->stmts,
                ...array_map(static fn(Stmt\Catch_ $catch): array => $catch->stmts, $statement->catches),
                $statement->finally->stmts ?? [],
            ],
            default => [],
        };
    }

    /**
     * @phpstan-assert-if-true Stmt\If_ $statement
     */
    private static function isGuard(Node $statement): bool
    {
        $isIfWithoutAlternative = $statement instanceof Stmt\If_ && null === $statement->else && [] === $statement->elseifs;

        return $isIfWithoutAlternative
            && [] === array_filter($statement->stmts, static fn(Stmt $inner): bool => !self::leavesTheBlock($inner));
    }

    private static function leavesTheBlock(Stmt $statement): bool
    {
        return self::isThrow($statement)
            || $statement instanceof Stmt\Return_
            || $statement instanceof Stmt\Continue_
            || $statement instanceof Stmt\Break_;
    }

    /**
     * @phpstan-assert-if-true Stmt\TryCatch $statement
     */
    private static function isTryThatOnlyTranslates(Node $statement): bool
    {
        if (!$statement instanceof Stmt\TryCatch) {
            return false;
        }
        $catchesThatDoMore = array_filter(
            $statement->catches,
            static fn(Stmt\Catch_ $catch): bool => 1 !== count($catch->stmts) || !self::isThrow($catch->stmts[0]),
        );

        return null === $statement->finally && [] === $catchesThatDoMore;
    }

    private static function isThrow(Stmt $statement): bool
    {
        return $statement instanceof Stmt\Expression && $statement->expr instanceof Expr\Throw_;
    }

    private static function hasUnnamedCompoundCondition(Node $node): bool
    {
        $isConditional = $node instanceof Stmt\If_ || $node instanceof Stmt\ElseIf_;
        $condition = $isConditional ? $node->cond : null;

        return $condition instanceof Expr\BinaryOp\BooleanAnd
            || $condition instanceof Expr\BinaryOp\BooleanOr
            || $condition instanceof Expr\BinaryOp\LogicalAnd
            || $condition instanceof Expr\BinaryOp\LogicalOr;
    }
}

$root = dirname(__DIR__);
$parser = new ParserFactory()->createForHostVersion();
$scan = new ControlFlowScan();
$breaches = [];
$functions = 0;
$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/src', FilesystemIterator::SKIP_DOTS));
foreach ($files as $file) {
    if (!$file instanceof SplFileInfo || 'php' !== $file->getExtension()) {
        continue;
    }
    $ast = $parser->parse((string) file_get_contents($file->getPathname())) ?? [];
    $relativePath = substr($file->getPathname(), strlen($root) + 1);
    $functions += $scan->functionCountIn($ast);
    $breaches = [...$breaches, ...$scan->breachesIn($ast, $relativePath)];
}

sort($breaches);
echo implode('', array_map(static fn(string $breach): string => $breach . PHP_EOL, $breaches));
printf('%d functions and closures in src/, %d breaches of the Control flow rules%s', $functions, count($breaches), PHP_EOL);

exit([] === $breaches ? 0 : 1);
