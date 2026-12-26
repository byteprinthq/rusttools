<?php

// Every class, function, constant and method our PHP names has to be there: a forgotten `use` is no fault for `php -l`, and it only shows when the line runs.
// Used like units.php. It takes the reader of PHP the panel brings along.
declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Facade;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Name;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\NodeVisitor\ParentConnectingVisitor;
use PhpParser\ParserFactory;

require '/app/vendor/autoload.php';
(require '/app/bootstrap/app.php')->make(Kernel::class)->bootstrap();

$asked = $wrong = 0;
$there = fn (string $name): bool => class_exists($name) || interface_exists($name) || trait_exists($name) || enum_exists($name);
$within = function (Node $node): string {
    while (($node = $node->getAttribute('parent')) !== null) {
        if ($node instanceof Node\Stmt\ClassLike) {
            return (string) ($node->namespacedName ?? '');
        }
    }

    return '';
};
/** Whether a method can be called on it: its own, or one a facade or a model hands on. */
$answers = function (string $class, string $method): bool {
    if (method_exists($class, $method)) {
        return true;
    }
    $behind = is_subclass_of($class, Facade::class) ? $class::getFacadeRoot() : null;

    return $behind !== null ? method_exists($behind, $method) || method_exists($behind, '__call') : ! is_subclass_of($class, Facade::class) && method_exists($class, '__callStatic');
};
$look = function (string $code) use ($there, $within, $answers, &$asked): array {
    $found = [];
    $nodes = (new ParserFactory)->createForHostVersion()->parse($code);
    $nodes = (new NodeTraverser(new NameResolver(null, ['preserveOriginalNames' => true]), new ParentConnectingVisitor))->traverse($nodes);
    foreach ((new PhpParser\NodeFinder)->find($nodes, fn (): bool => true) as $node) {
        $line = $node->getStartLine();
        if ($node instanceof Name) {
            $parent = $node->getAttribute('parent');
            if ($parent instanceof Node\Stmt\Namespace_ || $node->isSpecialClassName()) {
                continue;
            }
            $asked++;
            $name = $node->toString();
            $own = $node->getAttribute('namespacedName')?->toString();
            $ok = match (true) {
                $parent instanceof Expr\FuncCall => ($own !== null && function_exists($own)) || function_exists($name),
                $parent instanceof Expr\ConstFetch => ($own !== null && defined($own)) || defined($name) || in_array(strtolower($name), ['true', 'false', 'null'], true),
                // `use Some\Folder;` for what stands in it
                $parent instanceof Node\UseItem => $there($name) || str_contains($code, 'use '.$name.';') && preg_match('~\b'.preg_quote($parent->getAlias()->toString(), '~').'\\\\\w~', $code) === 1,
                // Other extensions, which may be missing: the places that use them ask for that first.
                default => $there($name) || in_array(explode('\\', $name)[0], ['Plans', 'Planner', 'Insights'], true),
            };
            $ok || $found[] = "line $line: $name";
        }
        $class = match (true) {
            ($node instanceof Expr\StaticCall || $node instanceof Expr\ClassConstFetch) && $node->class instanceof Name => in_array($node->class->toString(), ['self', 'static'], true) ? $within($node) : $node->class->toString(),
            $node instanceof Expr\MethodCall && $node->var instanceof Expr\Variable && $node->var->name === 'this' => $within($node),
            default => '',
        };
        if ($class !== '' && $class !== 'parent' && $node->name instanceof Node\Identifier && $there($class)) {
            $asked++;
            $what = $node->name->toString();
            $ok = $node instanceof Expr\ClassConstFetch ? $what === 'class' || (new ReflectionClass($class))->hasConstant($what) : $answers($class, $what) || ($node instanceof Expr\MethodCall && method_exists($class, '__call'));
            $ok || $found[] = "line $line: $class::$what";
        }
    }

    return array_values(array_unique($found));
};

// First the reader itself: it finds what is forgotten, and nothing else.
$bad = $look('<?php namespace ToolsforRust; use Illuminate\Support\Facades\Cache; final class Steps { function a() { Cache::get("x"); Forgotten::get(1); new Lost; nowhere(); strlen("x"); echo NOWHERE, PHP_EOL, self::GONE; Cache::nothingLikeIt(); $this->missing(); } }');
$want = ['line 1: ToolsforRust\Forgotten', 'line 1: ToolsforRust\Lost', 'line 1: nowhere', 'line 1: NOWHERE', 'line 1: ToolsforRust\Steps::GONE', 'line 1: ToolsforRust\Steps::missing'];
if (($missed = array_diff($want, $bad)) !== []) {
    $wrong++;
    echo 'WRONG the reader misses: ', implode(', ', $missed), "\n";
}
$asked = 0;
$root = dirname(__DIR__);
$files = 0;
foreach (['php', 'database', 'routes'] as $folder) {
    if (! is_dir("$root/$folder")) {
        continue;
    }
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$root/$folder", FilesystemIterator::SKIP_DOTS)) as $file) {
        if ($file->getExtension() !== 'php') {
            continue;
        }
        $files++;
        foreach ($look((string) file_get_contents($file->getPathname())) as $one) {
            $wrong++;
            echo 'WRONG ', substr($file->getPathname(), strlen($root) + 1), " $one\n";
        }
    }
}
if ($files < 20) {
    $wrong++;
    echo "WRONG only $files files were read\n";
}
echo "$asked asked, $wrong wrong\n";
exit($wrong === 0 ? 0 : 1);
