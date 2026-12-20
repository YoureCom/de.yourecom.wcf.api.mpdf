<?php

/**
 * YoureCom Standard: architecture rules (close to the core of WoltLab Suite 6.2). Managed by _dev/standard (apply.php),
 * do not edit here.
 *  - list-page:     lists are AbstractGridViewPage (ACP) or AbstractListViewPage, not SortablePage/MultipleLinkPage
 *  - object-action: no `{objectAction}`/`jsObjectActionContainer` in templates, actions are interactions with RPC endpoints
 *  - clipboard:     no clipboard actions, mass actions are bulk interactions of the grid/list view
 *  - toggle-action: no IToggleAction/TDatabaseObjectToggle, enabling and disabling are RPC endpoints with a command
 *  - ajax-method:   no custom `validate*()` AJAX entry points in AbstractDatabaseObjectAction classes (RPC endpoints)
 *  - endpoint-validate-action: RPC endpoints never call validateAction() (it rejects every name of `$requireACP`)
 *  - require-acp:   create/update/delete cannot be called through AJAX from the frontend: in `$requireACP` unless the
 *                   action denies them anyway (no `$permissions*` and no own `validate*()`). `$requireACP` only blocks AJAX
 *                   requests from outside the ACP (validateAction()); forms, commands, cronjobs and RPC endpoints still run
 *                   the method, also in the frontend (core: UserAction `create` from RegisterForm). An endpoint that calls
 *                   validateX() directly bypasses `$requireACP`: for an ACP-only method the endpoint or validateX() has to
 *                   check `admin.general.canUseAcp` or an administrator permission itself (not checked here, the rule
 *                   cannot tell ACP-only methods from frontend methods)
 *  - acp-menu:      ACP menu items are registered with the ItemCollecting event (listener in the bootstrap), acpMenu.xml
 *                   only holds <delete> entries for removing old items
 *  - cache-builder: caches are eager (AbstractEagerCache) or tolerant (AbstractTolerantCache) caches of 6.2, not
 *                   AbstractCacheBuilder/AbstractLegacyCacheBuilder
 *  - legacy-form:   forms use the form builder (AbstractFormBuilderForm), not AbstractForm/AbstractAcpForm
 *  - listener-instanceof: event listener classes check `$eventObj` with instanceof
 *  - legacy-listener:     eventListener.xml imports legacy listeners, use PSR-14 events and listeners registered in the
 *                         bootstrap (keep only <delete>)
 *  - legacy-ajax:   TypeScript, JavaScript and templates call DatabaseObjectActions (`WoltLabSuite/Core/Ajax`,
 *                   `dboAction`, `className: "…\data\…Action"`, `WCF.Action.*`, `ajax-proxy`), use RPC endpoints
 *  - core-table-write: no INSERT/UPDATE/DELETE/REPLACE on the tables of a base plugin (`coreTables` in
 *                   tests/lint/config.php), write through the commands of the base plugin; reading and the update
 *                   scripts in files/acp stay allowed
 *  - open-redirect:  a RedirectResponse to a request value (`$_GET/$_POST/$_REQUEST`, `returnURL`) needs an
 *                   ApplicationHandler::isInternalURL() check in the same file
 *  - grid-view-access: a grid view with an ID constructor parameter (comes from the client when rows are reloaded) whose
 *                   isAccessible() only checks `userID > 0`, it has to check access to the parent object
 *  - link-application: `{link controller='X'}` in templates/ of an application without `application=` for a controller
 *                   (Page/Form/Action) of the plugin itself, it resolves against wcf
 *  - sql-concat:    `->query()`/`->prepare()`/`->prepareStatement()`/`->prepareUnmanaged()` with a string built by
 *                   concatenation (literal `.` $var or a variable that was built with `.=`; calls, casts, constants and
 *                   bracketed parts, `?` placeholder lists, `$this->databasePrefix`,
 *                   `$this->tableName` and `->sqlConditionJoins` are not reported) instead of a literal SQL
 *                   string with `?` placeholders bound through execute(). Same risk as classic SQL injection regardless
 *                   of where the value comes from (Marcel 21.10.2026, Sitzung). Use `prepare()`: prepareStatement() is
 *                   deprecated in 6.2 and, like prepareUnmanaged(), does not resolve `app1_` table names. `query()` on a
 *                   DOMXPath variable is XPath, not SQL, and is skipped
 *  - sql-variable:  `->prepare()`/`->prepareStatement()`/`->prepareUnmanaged()` always take `$sql` as first argument:
 *                   the SQL is assigned to `$sql` before, never written into the call or passed as another expression
 *                   (`$this->sql`, `$data['sql']`). Checked in files/, files_wcf/ and tests/ (Marcel 22.10.2026). An
 *                   argument that is visibly an array (`[…]`, `array(…)`, `array_*(…)`) is no SQL, it is the prepare()
 *                   of another interface such as IViewableLikeProvider::prepare(array $likes). Only calls on the database
 *                   (`getDB()`, `$db`, `->database`, `$pdo`) or with an SQL literal count
 *  - reflection:    no ReflectionProperty/ReflectionMethod/ReflectionObject/ReflectionClassConstant, no ReflectionClass
 *                   (directly or through a variable) that reads members or creates objects without constructor, no
 *                   setAccessible(), no Closure::bind()/bindTo() in files/ and files_wcf/, comments aside: they reach
 *                   into internals of the core or other plugins (WoltLab review 12/2026). Reading the short name of a
 *                   class (ReflectionClass::getShortName()) stays allowed. Not covered: Closure::call(), a
 *                   ReflectionClass handed over between variables
 *  - form-check-after-save: a form (class extending …Form) throws PermissionDeniedException/IllegalLinkException in
 *                   readData() after parent::readData(): AbstractForm::readData() has already submitted and saved the
 *                   form by then (Shop licence form 12/2026). Check access in readParameters()
 *  - form-hidden-id: a form reads an ID from the request under two names (`id` and `productID`) and keeps one of them
 *                   as HiddenFormField without overwriting it with the checked value (`['productID'] = …`,
 *                   `'productID' => $this->…` or getNodeById('productID') in readFormParameters()): a request with `?id=` of an allowed object and a changed hidden field
 *                   saves to another object. `$this->additionalFields[…]` does not count, the form data overwrites it
 *                   (AbstractFormBuilderForm::save()). Not covered: the check and the hidden field in different classes
 *
 * Rules that need the types of PHPStan are PHPStan rules (tests/phpstan): getPermission() compared with true/false
 * (yourecom.permissionStrict), legacy actions that change data without the token (yourecom.secureAction), endpoints that
 * bypass $requireACP (yourecom.endpointRequireAcp).
 *
 * Known findings that cannot be changed yet are listed in tests/lint/config.php (`architectureKnown`: relative file
 * => list of rules); entries that no longer match make the check fail, so the list can only shrink.
 *
 * Usage: php tests/lint/check-architecture.php
 */

namespace yourecom\standard;

require __DIR__ . '/lib.php';

const LEGACY_LIST_PAGES = 'SortablePage|MultipleLinkPage|AbstractListPage';

/** calls of DatabaseObjectActions from TypeScript, JavaScript and templates (the AJAX API before RPC endpoints) */
const LEGACY_AJAX = [
    '~[\x22\x27]WoltLabSuite/Core/Ajax(?:/DboAction)?[\x22\x27]~' => 'WoltLabSuite/Core/Ajax',
    '~\b(?:define|require)\s*\(\s*\[[^\]]*[\x22\x27]Ajax[\x22\x27]~' => 'AMD module Ajax',
    '~\bdboAction\b~' => 'dboAction',
    '~[\x22\x27][a-z]\w*(?:\x5C{1,2}\w+)*\x5C{1,2}data\x5C{1,2}(?:\w+\x5C{1,2})*\w+Action[\x22\x27]~' => 'class name of a DatabaseObjectAction',
    '~\bWCF\.Action\.\w+~' => 'WCF.Action',
    '~ajax-proxy~' => 'ajax-proxy',
];

/**
 * Returns the tokens from $start up to the end of the expression: a `,`, `;` or closing bracket outside of all brackets.
 *
 * @param list<mixed> $tokens tokens without whitespace and comments
 * @return list<mixed>
 */
function expressionTokens(array $tokens, int $start): array
{
    $depth = 0;
    $expression = [];
    for ($i = $start, $count = \count($tokens); $i < $count; $i++) {
        $text = \is_array($tokens[$i]) ? $tokens[$i][1] : $tokens[$i];
        if (\in_array($text, ['(', '[', '{', '${'], true)) {
            $depth++;
        } elseif (\in_array($text, [')', ']', '}'], true)) {
            if ($depth === 0) {
                break;
            }
            $depth--;
        } elseif ($depth === 0 && ($text === ',' || $text === ';')) {
            break;
        }
        $expression[] = $tokens[$i];
    }

    return $expression;
}

/** operands that are SQL by their purpose: table names can't be bound as `?`, the join fragments belong to the list of the core */
const SQL_OPERANDS = '~^(?:\$this->(?:databasePrefix|tableName)|\$\w+(?:->\w+)?->sqlConditionJoins)$~';

/**
 * Tells what an expression assigned to a variable holds: a `?` placeholder list in one of the fixed forms ('list'), only a
 * literal of brackets, commas and `?` such as the initial '' ('literal') or anything else ('other').
 *
 * @param list<mixed> $expression tokens without whitespace and comments
 */
function placeholderKind(array $expression): string
{
    // string literals become Q (brackets, commas and `?` with at least one `?`), E (the same without `?`) or S (other)
    $code = '';
    foreach ($expression as $token) {
        if (\is_array($token) && $token[0] === \T_CONSTANT_ENCAPSED_STRING) {
            $content = \substr($token[1], 1, -1);
            $code .= \preg_match('~^[()?, ]*$~', $content) !== 1 ? 'S' : (\str_contains($content, '?') ? 'Q' : 'E');
        } else {
            $code .= \is_array($token) ? $token[1] : $token;
        }
    }
    if ($code === 'Q' || $code === 'E') {
        return 'literal';
    }
    // one argument without a comma outside of its brackets; the counts of str_repeat() and array_fill() are integers
    $define = '(?(DEFINE)(?<b>\((?:[^()]|(?&b))*\))(?<a>(?:[^(),]|(?&b))+)'
        . '(?<repeat>\x5C?str_repeat\(Q,(?&a)\)(?:\.Q)?)'
        . '(?<fill>\x5C?implode\([QE],\x5C?array_fill\((?&a),(?&a),Q\)\))'
        . '(?<core>(?&repeat)|(?&fill)))';
    $form = '(?:(?&core)|\x5C?(?:rtrim|trim)\((?&core)(?:,[QE])?\)|\x5C?substr\((?&core)(?:,-?\d+)+\))';

    return \preg_match('~' . $define . '^' . $form . '$~', $code) === 1 ? 'list' : 'other';
}

/**
 * Returns the variables that only ever hold `?` placeholder lists. Every occurrence of such a variable in the file is either
 * an assignment of a list (or of a literal like '') or a read in a string; anything that could write another value
 * (`.=`, `??=`, `[]`, foreach, destructuring, references, parameters, arguments) takes the status away.
 *
 * @param list<mixed> $tokens tokens without whitespace and comments
 * @return list<string>
 */
function placeholderLists(array $tokens): array
{
    $lists = [];
    $others = [];
    foreach ($tokens as $i => $token) {
        if (!\is_array($token) || $token[0] !== \T_VARIABLE) {
            continue;
        }
        $name = $token[1];
        $previous = $tokens[$i - 1] ?? null;
        $next = $tokens[$i + 1] ?? null;
        $previousText = \is_array($previous) ? $previous[1] : $previous;
        $previousId = \is_array($previous) ? $previous[0] : null;
        if ($next === '=' && !\in_array($previousText, ['&', '::'], true)) {
            $expression = expressionTokens($tokens, $i + 2);
            // the default of a parameter ends with `,` or `)`: the caller can pass anything, so it is no assignment
            $kind = ($tokens[$i + 2 + \count($expression)] ?? null) === ';' ? placeholderKind($expression) : 'other';
            if ($kind === 'list') {
                $lists[$name] = true;
            } elseif ($kind === 'other') {
                $others[$name] = true;
            }
            continue;
        }
        $read = (\in_array($next, ['.', ';', ')', '"', '}', ':'], true) || (\is_array($next) && $next[0] === \T_ENCAPSED_AND_WHITESPACE))
            && ($previousText === '.' || $previousText === '"' || $previousText === '?'
                || \in_array($previousId, [\T_ENCAPSED_AND_WHITESPACE, \T_CURLY_OPEN], true));
        // "IN (" . $list . ")" also starts an expression: $list . ')'
        if (!$read && !($next === '.' && \in_array($previousText, ['=', '(', ',', 'return'], true))) {
            $others[$name] = true;
        }
    }

    return \array_keys(\array_diff_key($lists, $others));
}

/**
 * Tells whether an expression joins a variable into a string. Only the operands of a concatenation outside of all brackets
 * count, and only those that start with a variable and do not end with `)`: calls, casts, constants and bracketed
 * expressions (placeholder lists, LIMIT numbers) are mostly harmless, condition builders are the WoltLab way.
 *
 * @param list<mixed> $expression
 * @param list<string> $builders variables that hold a condition builder
 * @param list<string> $lists variables that only hold `?` placeholder lists, properties of the same name don't count
 */
function joinsValue(array $expression, array $builders, array $lists = []): bool
{
    $operands = [[]];
    // operands that have a `.` next to them: in `$x ? 'a' . 'b' : 'c'` the condition is not joined into the string
    $joined = [];
    $depth = 0;
    foreach ($expression as $token) {
        $text = \is_array($token) ? $token[1] : $token;
        if (\in_array($text, ['(', '[', '{', '${'], true)) {
            $depth++;
        } elseif (\in_array($text, [')', ']', '}'], true)) {
            $depth--;
        } elseif ($depth === 0 && \in_array($text, ['.', '?', ':', '??'], true)) {
            if ($text === '.') {
                $joined[\count($operands) - 1] = true;
                $joined[\count($operands)] = true;
            }
            $operands[] = [];
            continue;
        }
        $operands[\count($operands) - 1][] = $token;
    }
    foreach (\array_keys($joined) as $index) {
        $operand = $operands[$index];
        $first = $operand[0] ?? null;
        if (!\is_array($first) || $first[0] !== \T_VARIABLE || $operand[\count($operand) - 1] === ')') {
            continue;
        }
        $name = $first[1];
        // $this->conditions, a property typed as condition builder
        if ($name === '$this' && \count($operand) === 3 && \is_array($operand[2])) {
            $name = '$' . $operand[2][1];
        }
        $code = \implode('', \array_map(static fn ($part): string => \is_array($part) ? $part[1] : $part, $operand));
        if (
            !\in_array($name, $builders, true)
            && !(\count($operand) === 1 && \in_array($name, $lists, true))
            && \preg_match(SQL_OPERANDS, $code) !== 1
        ) {
            return true;
        }
    }

    return false;
}

/**
 * Returns the messages of the sql-concat rule for one PHP file.
 *
 * @return list<string>
 */
function sqlConcatenations(string $source): array
{
    $tokens = \array_values(\array_filter(
        \token_get_all($source),
        static fn ($token): bool => !\is_array($token) || !\in_array($token[0], [\T_WHITESPACE, \T_COMMENT, \T_DOC_COMMENT], true)
    ));
    \preg_match_all('~\bConditionBuilder\s+(\$\w+)|\b\w*ConditionBuilder\s+(\$\w+)|(\$\w+)\s*=\s*new\s+[\w\\\\]*ConditionBuilder\b~', $source, $matches);
    $builders = \array_values(\array_filter([...$matches[1], ...$matches[2], ...$matches[3]]));
    \preg_match_all('~(\$\w+)\s*=\s*(?:clone\s+)?\$[\w>()-]*?->\s*getConditionBuilder\(\)\s*;~', $source, $matches);
    \array_push($builders, ...$matches[1]);
    \preg_match_all('~(\$\w+)\s*=\s*clone\s+(\$\w+)\s*;~', $source, $matches, \PREG_SET_ORDER);
    foreach ($matches as $match) {
        if (\in_array($match[2], $builders, true)) {
            $builders[] = $match[1];
        }
    }
    $lists = placeholderLists($tokens);
    // DOMXPath::query() takes an XPath expression, not SQL
    \preg_match_all('~\bDOMXPath\s+(\$\w+)|(\$\w+)\s*=\s*new\s+\\\\?DOMXPath\b~', $source, $matches);
    $xpathVariables = \array_filter([...$matches[1], ...$matches[2]]);

    $concatenated = [];
    foreach ($tokens as $i => $token) {
        if (!\is_array($token) || $token[0] !== \T_VARIABLE) {
            continue;
        }
        $operator = $tokens[$i + 1] ?? null;
        if (\is_array($operator) && $operator[0] === \T_CONCAT_EQUAL) {
            $concatenated[$token[1]] = true;
        } elseif ($operator === '=' && joinsValue(expressionTokens($tokens, $i + 2), $builders, $lists)) {
            $concatenated[$token[1]] = true;
        }
    }

    $messages = [];
    foreach ($tokens as $i => $token) {
        if (!\is_array($token) || !\in_array($token[0], [\T_OBJECT_OPERATOR, \T_NULLSAFE_OBJECT_OPERATOR], true)) {
            continue;
        }
        $method = $tokens[$i + 1] ?? null;
        if (
            !\is_array($method) || !\in_array($method[1], ['query', 'prepare', 'prepareStatement', 'prepareUnmanaged'], true)
            || ($tokens[$i + 2] ?? null) !== '('
        ) {
            continue;
        }
        $receiver = \is_array($tokens[$i - 1] ?? null) ? $tokens[$i - 1][1] : '';
        if ($method[1] === 'query' && \in_array($receiver, $xpathVariables, true)) {
            continue;
        }
        $argument = expressionTokens($tokens, $i + 3);
        $first = $argument[0] ?? null;
        // query() and prepare() are common method names: only the database, an SQL literal or $sql count
        if (!(\is_array($first) && $first[1] === '$sql') && !preparesSql($tokens, $i, $i + 3)) {
            continue;
        }
        if (joinsValue($argument, $builders, $lists)) {
            $messages[] = "->{$method[1]}() with inline string concatenation, use ->prepare() with a literal SQL string and ? placeholders";
        } elseif (\is_array($first) && isset($concatenated[$first[1]])) {
            $messages[] = "->{$method[1]}({$first[1]}) where {$first[1]} is built by concatenation, use ->prepare() with a literal SQL string and ? placeholders";
        }
    }

    return $messages;
}

/**
 * Tells whether a prepare() call is one of the database: by its receiver or by an SQL literal as argument.
 *
 * @param list<mixed> $tokens
 */
function preparesSql(array $tokens, int $operator, ?int $argument): bool
{
    $before = '';
    for ($i = $operator - 1; $i >= 0 && $i >= $operator - 8; $i--) {
        $text = \is_array($tokens[$i]) ? $tokens[$i][1] : $tokens[$i];
        $before = $text . $before;
    }
    if (\preg_match('~(?:getDB\(\)|getDatabase\(\)|(?:\$|->|::)\w*(?:db|DB|Db|database|Database|pdo|PDO|connection|Connection|dbh|dbObj))\s*$~', $before)) {
        return true;
    }
    if ($argument === null) {
        return false;
    }
    // the literal starts in the first token, or in the next one after a `"` or a heredoc start
    $literal = '';
    for ($i = $argument; $i < $argument + 2; $i++) {
        $token = $tokens[$i] ?? '';
        $text = \is_array($token) ? $token[1] : $token;
        $literal .= \is_array($token) && $token[0] === \T_START_HEREDOC ? '' : $text;
    }

    return \preg_match('~^[\x22\x27]?[\s(]*(?:SELECT|INSERT|UPDATE|DELETE|REPLACE|CREATE|ALTER|DROP|SHOW|TRUNCATE)\b~i', $literal) === 1;
}

/** @var array<string, list<string>> $findings relative file => rules */
$findings = [];
/** @var array<string, string> $messages "file|rule" => message */
$messages = [];

$report = static function (string $file, string $rule, string $message) use (&$findings, &$messages): void {
    $findings[$file][] = $rule;
    $messages["{$file}|{$rule}"] ??= "{$file}: [{$rule}] {$message}";
};

foreach (files(['files', 'files_wcf'], ['.php']) as $relative => $path) {
    $source = (string)\file_get_contents($path);

    if (\preg_match('~\bextends\s+\\\\?(?:wcf\\\\page\\\\)?(' . LEGACY_LIST_PAGES . ')\b~', $source, $match)) {
        $report($relative, 'list-page', "extends {$match[1]}, use AbstractGridViewPage (ACP) or AbstractListViewPage with a grid/list view");
    }

    if (\preg_match('~\bextends\s+\\\\?(?:wcf\\\\system\\\\clipboard\\\\action\\\\)?AbstractClipboardAction\b~', $source)) {
        $report($relative, 'clipboard', 'clipboard action, use bulk interactions of the grid/list view');
    }

    if (\preg_match('~\bextends\s+\\\\?(?:wcf\\\\system\\\\cache\\\\builder\\\\)?(?:AbstractCacheBuilder|AbstractLegacyCacheBuilder|AbstractSortedUserCacheBuilder)\b~', $source)) {
        $report($relative, 'cache-builder', 'cache builder, use an eager (AbstractEagerCache) or tolerant (AbstractTolerantCache) cache');
    }

    if (\preg_match('~\bextends\s+\\\\?(?:wcf\\\\(?:acp\\\\)?form\\\\)?(AbstractForm|AbstractAcpForm|AbstractCaptchaForm)\b~', $source, $match)) {
        $report($relative, 'legacy-form', "extends {$match[1]}, use the form builder (AbstractFormBuilderForm)");
    }

    if (
        \preg_match('~\bimplements\b[^{]*\bIParameterizedEventListener\b|\bextends\s+\\\\?(?:wcf\\\\system\\\\event\\\\listener\\\\)?AbstractEventListener\b~', $source)
        && !\str_contains($source, 'instanceof')
    ) {
        $report($relative, 'listener-instanceof', 'event listener without an instanceof check of $eventObj');
    }

    if (
        \preg_match('~new\s+RedirectResponse\(\s*(?:\$_(?:GET|POST|REQUEST)\b|\$this->(?:returnURL|redirectURL|url)\b)~', $source)
        && !\str_contains($source, 'isInternalURL')
    ) {
        $report($relative, 'open-redirect', 'redirect to a request value without ApplicationHandler::isInternalURL()');
    }
    // reaching into private or protected members of other classes breaks silently with every update of the core
    $code = withoutComments($source);
    $reflection = [];
    if (\preg_match_all('~\bnew\s+\\\\?(ReflectionProperty|ReflectionMethod|ReflectionObject|ReflectionClassConstant)\s*\(~i', $code, $reflectionMatches)) {
        \array_push($reflection, ...$reflectionMatches[1]);
    }
    $memberAccess = 'newInstanceWithoutConstructor|getProperty|getProperties|getMethod|getMethods|getStaticPropertyValue|setStaticPropertyValue|getReflectionConstant|getReflectionConstants';
    if (\preg_match_all('~\(\s*new\s+\\\\?ReflectionClass\s*\((?:[^()]|\([^()]*\))*\)\s*\)\s*->\s*(' . $memberAccess . ')\s*\(~i', $code, $reflectionMatches)) {
        \array_push($reflection, ...\array_map(static fn (string $method): string => "ReflectionClass::{$method}()", $reflectionMatches[1]));
    }
    if (\preg_match_all('~(\$\w+)\s*=\s*new\s+\\\\?ReflectionClass\b~i', $code, $reflectionVariables)) {
        foreach (\array_unique($reflectionVariables[1]) as $variable) {
            if (\preg_match_all('~' . \preg_quote($variable, '~') . '\s*->\s*(' . $memberAccess . ')\s*\(~i', $code, $reflectionMatches)) {
                \array_push($reflection, ...\array_map(static fn (string $method): string => "ReflectionClass::{$method}()", $reflectionMatches[1]));
            }
        }
    }
    if (\preg_match('~->\s*setAccessible\s*\(~i', $code)) {
        $reflection[] = 'setAccessible()';
    }
    if (\preg_match('~\bClosure::bind\s*\(|->\s*bindTo\s*\(~i', $code)) {
        $reflection[] = 'Closure::bind()/bindTo()';
    }
    if ($reflection !== []) {
        $report($relative, 'reflection', 'reaches into other classes with ' . \implode(', ', \array_unique($reflection)) . ', use their public API, an event or the permissions of the core (ask before building around the core)');
    }

    // AbstractForm::readData() submits and saves the form, a check after parent::readData() comes too late
    if (\preg_match('~\bextends\s+\\\\?(?:\w+\\\\)*\w*Form\b~', $code)) {
        $readData = methodBody($code, 'readData');
        $parentCall = $readData === null ? false : \stripos($readData, 'parent::readData(');
        if (
            $readData !== null && $parentCall !== false
            && \preg_match('~\bthrow\s+new\s+\\\\?(?:\w+\\\\)*(PermissionDeniedException|IllegalLinkException)\b~', \substr($readData, $parentCall), $match)
        ) {
            $report($relative, 'form-check-after-save', "readData() throws {$match[1]} after parent::readData(), which already saved the form; check access in readParameters()");
        }

        // the ID that readParameters() checked must be the one that is saved, a hidden field can be changed by the client
        $sourcesByProperty = [];
        \preg_match_all('~\$this->(\w+)\s*=(?!=)([^;]*)~', $code, $assignments, \PREG_SET_ORDER);
        foreach ($assignments as [, $property, $value]) {
            \preg_match_all('~\$_(?:REQUEST|GET|POST)\[\s*[\x22\x27](\w+)[\x22\x27]\s*\]~', $value, $requestKeys);
            foreach ($requestKeys[1] as $key) {
                if (isIdName($key)) {
                    $sourcesByProperty[$property][$key] = $key;
                }
            }
        }
        $readFormParameters = methodBody($code, 'readFormParameters') ?? '';
        \preg_match_all('~\bHiddenFormField::create\(\s*[\x22\x27](\w+)[\x22\x27]~', $code, $hiddenFields);
        foreach (\array_unique($hiddenFields[1]) as $hidden) {
            $otherSources = [];
            foreach ($sourcesByProperty as $sources) {
                if (isset($sources[$hidden])) {
                    \array_push($otherSources, ...\array_values(\array_diff($sources, [$hidden])));
                }
            }
            $otherSources = \array_unique($otherSources);
            $quoted = '[\x22\x27]' . \preg_quote($hidden, '~') . '[\x22\x27]';
            if (
                isIdName($hidden)
                && $otherSources !== []
                && !\preg_match('~(?<!additionalFields)\[\s*' . $quoted . '\s*\]\s*=(?![=>])|' . $quoted . '\s*=>\s*\$this->~', $code)
                && !\preg_match('~getNodeById\(\s*' . $quoted . '\s*\)~', $readFormParameters)
            ) {
                $report($relative, 'form-hidden-id', "hidden field {$hidden} is saved, but the form also reads " . \implode(', ', $otherSources) . " from the request: set ['data']['{$hidden}'] to the checked ID in a data processor or drop the hidden field");
            }
        }
    }

    // an RPC request is never an ACP request: validateAction() rejects every name in $requireACP there
    if (\str_contains($relative, '/system/endpoint/') && \preg_match('~->validateAction\(\)~', $source)) {
        $report($relative, 'endpoint-validate-action', 'RPC endpoint calls validateAction(), call the check directly (e.g. validateDelete()) or check in the endpoint/command');
    }

    // SQL built by concatenation instead of `?` placeholders: same risk as classic SQL injection, whether or not the
    // value comes from user input
    foreach (sqlConcatenations($source) as $message) {
        $report($relative, 'sql-concat', $message);
    }

    // rows are reloaded through core/grid-views/rows with the grid view parameters of the client: a grid view that takes
    // such a parameter (an ID of a parent object) must check access to that object, not only that someone is logged in
    if (
        \preg_match('~\bextends\s+\\\\?(?:wcf\\\\system\\\\gridView\\\\)?AbstractGridView\b~', $source)
        && \preg_match('~function\s+__construct\s*\([^)]*\$\w+ID\b~', $source)
        && \preg_match('~function\s+isAccessible\s*\(\s*\)[^{]*\{\s*return\s+WCF::getUser\(\)->userID\s*>\s*0\s*;~', $source)
    ) {
        $report($relative, 'grid-view-access', 'grid view with an ID parameter whose isAccessible() only checks the login, check access to the parent object (e.g. canEdit())');
    }

    if (!\preg_match('~\bextends\s+\\\\?(?:wcf\\\\data\\\\)?AbstractDatabaseObjectAction\b~', $source)) {
        continue;
    }

    if (\preg_match('~\bIToggleAction\b|\bTDatabaseObjectToggle\b~', $source)) {
        $report($relative, 'toggle-action', 'IToggleAction/TDatabaseObjectToggle, use enable/disable RPC endpoints with a command');
    }

    \preg_match_all('~public\s+function\s+(validate\w+)\s*\(~', $source, $matches);
    $custom = \array_diff($matches[1], ['validateCreate', 'validateUpdate', 'validateDelete']);
    if ($custom !== []) {
        $report($relative, 'ajax-method', 'AJAX entry points ' . \implode(', ', $custom) . '(), use RPC endpoints');
    }

    // AJAX (AJAXProxyAction -> validateAction()) reaches create/update/delete from the frontend only if the name is not
    // in $requireACP and the action can pass validate*(): with $permissions* set or an own validate*() method
    // (the core's validate*() deny everything without $permissions*); RPC endpoints never go through this check
    $requireAcp = [];
    if (\preg_match('~\$requireACP\s*=\s*\[([^\]]*)\]~', $source, $match)) {
        \preg_match_all('~[\'"](\w+)[\'"]~', $match[1], $names);
        $requireAcp = $names[1];
    }
    $reachable = [];
    foreach (['create', 'update', 'delete'] as $name) {
        if (\in_array($name, $requireAcp, true)) {
            continue;
        }
        $permissions = '~\$permissions' . \ucfirst($name) . '\s*=\s*\[\s*[\'"]~';
        $validator = '~function\s+validate' . \ucfirst($name) . '\s*\(~';
        if (\preg_match($permissions, $source) || \preg_match($validator, $source)) {
            $reachable[] = $name;
        }
    }
    if ($reachable !== []) {
        $report($relative, 'require-acp', 'the frontend can call ' . \implode(', ', $reachable) . ' through AJAX, add them to $requireACP (forms and endpoints with executeAction() keep working; an endpoint that calls validate' . \ucfirst($reachable[0]) . '() directly bypasses $requireACP and has to check the ACP or an administrator permission itself if the method is ACP-only)');
    }
}

foreach (files(templateDirectories(), ['.tpl']) as $relative => $path) {
    $source = (string)\file_get_contents($path);

    if (\preg_match('~\{objectAction\b|jsObjectActionContainer~', $source)) {
        $report($relative, 'object-action', '{objectAction}/jsObjectActionContainer, use interactions (quick interactions for toggles)');
    }

    if (\preg_match('~jsClipboard(?:Container|Item|Editor|MarkAll)|Controller/Clipboard~', $source)) {
        $report($relative, 'clipboard', 'clipboard markup, use bulk interactions of the grid/list view');
    }

    // without `application` a link resolves against wcf: controllers of the plugin's own application need it
    if (\str_starts_with($relative, 'templates/') && (applications()['templates'] ?? 'wcf') !== 'wcf') {
        \preg_match_all('~\{(?:link|anchor)\s+([^}]*)\}~', $source, $tags);
        foreach ($tags[1] as $arguments) {
            if (
                \preg_match('~\bcontroller=[\x22\x27](\w+)[\x22\x27]~', $arguments, $controller)
                && !\str_contains($arguments, 'application=')
                && (\glob(ROOT . '/files/lib/*/' . $controller[1] . '{Page,Form,Action}.class.php', \GLOB_BRACE) ?: []) !== []
            ) {
                $report($relative, 'link-application', "{link controller='{$controller[1]}'} without application, the controller belongs to this plugin's application");
            }
        }
    }
}

$legacyAjax = static function (string $relative, string $source) use ($report): void {
    $found = [];
    foreach (LEGACY_AJAX as $pattern => $label) {
        if (\preg_match($pattern, $source)) {
            $found[] = $label;
        }
    }
    if ($found !== []) {
        $report($relative, 'legacy-ajax', 'legacy AJAX (' . \implode(', ', $found) . '), use RPC endpoints');
    }
};

foreach (files(['ts'], ['.ts']) as $relative => $path) {
    if (!\str_ends_with($relative, '.test.ts') && !\str_ends_with($relative, '.d.ts')) {
        $legacyAjax($relative, (string)\file_get_contents($path));
    }
}

// hand-written JavaScript; the committed build of ts/ is checked through its sources
$jsBuildDir = config()['jsBuildDir'];
foreach (files(['files', 'files_wcf'], ['.js']) as $relative => $path) {
    if (\str_ends_with($relative, '.min.js') || ($jsBuildDir !== null && \str_starts_with($relative, \rtrim($jsBuildDir, '/') . '/'))) {
        continue;
    }
    $legacyAjax($relative, (string)\file_get_contents($path));
}

// templates with {objectAction}/jsObjectActionContainer are already reported as object-action
foreach (files(templateDirectories(), ['.tpl']) as $relative => $path) {
    if (!\in_array('object-action', $findings[$relative] ?? [], true)) {
        $legacyAjax($relative, (string)\file_get_contents($path));
    }
}

// SQL is assigned to $sql first, the statement is prepared from that variable (Marcel 22.10.2026): no SQL literal and
// no other expression ($this->sql, $data['sql']) inside the call, also not in tests
foreach (files(['files', 'files_wcf', 'tests'], ['.php']) as $relative => $path) {
    $tokens = \token_get_all((string)\file_get_contents($path));
    $count = \count($tokens);
    for ($i = 0; $i < $count; $i++) {
        if (!\is_array($tokens[$i]) || !\in_array($tokens[$i][0], [\T_OBJECT_OPERATOR, \T_NULLSAFE_OBJECT_OPERATOR], true)) {
            continue;
        }
        $name = nextToken($tokens, $i, 1);
        if ($name === null || !\is_array($tokens[$name]) || !\in_array($tokens[$name][1], ['prepare', 'prepareStatement', 'prepareUnmanaged'], true)) {
            continue;
        }
        $open = nextToken($tokens, $name, 1);
        if ($open === null || $tokens[$open] !== '(') {
            continue;
        }
        $argument = nextToken($tokens, $open, 1);
        $after = $argument === null ? null : nextToken($tokens, $argument, 1);
        $isArray = $argument !== null && ($tokens[$argument] === '[' || (\is_array($tokens[$argument])
            && (\in_array($tokens[$argument][0], [\T_ARRAY], true) || \str_starts_with(\ltrim($tokens[$argument][1], '\\'), 'array_'))
            && $after !== null && $tokens[$after] === '('));
        if ($isArray || !preparesSql($tokens, $i, $argument)) {
            continue;
        }
        $isSqlVariable = $argument !== null && \is_array($tokens[$argument]) && $tokens[$argument][0] === \T_VARIABLE
            && $tokens[$argument][1] === '$sql' && $after !== null && \in_array($tokens[$after], [',', ')'], true);
        if (!$isSqlVariable) {
            $report($relative, 'sql-variable', "line {$tokens[$i][2]}: ->{$tokens[$name][1]}() takes the SQL from \$sql, assign the SQL to \$sql first");
        }
    }
}

$clipboardXml = ROOT . '/clipboardAction.xml';
if (\is_file($clipboardXml) && \str_contains((string)\file_get_contents($clipboardXml), '<import>')) {
    $report('clipboardAction.xml', 'clipboard', 'installs clipboard actions, use bulk interactions (keep only <delete>)');
}

$coreTables = config()['coreTables'];
if ($coreTables !== []) {
    $tables = \implode('|', \array_map(static fn (string $table): string => \preg_quote($table, '~'), $coreTables));
    $pattern = '~\b(?:INSERT\s+(?:IGNORE\s+)?INTO|REPLACE\s+INTO|UPDATE|DELETE\s+FROM)\s+(' . $tables . ')\b~i';

    // update scripts in files/acp migrate data and may write the tables directly
    foreach (files(['files/lib', 'files_wcf/lib'], ['.php']) as $relative => $path) {
        if (\preg_match($pattern, (string)\file_get_contents($path), $match)) {
            $report($relative, 'core-table-write', "writes {$match[1]} directly, use the commands of the base plugin");
        }
    }
}

$eventListenerXml = ROOT . '/eventListener.xml';
if (\is_file($eventListenerXml) && \str_contains((string)\file_get_contents($eventListenerXml), '<import>')) {
    $report('eventListener.xml', 'legacy-listener', 'imports event listeners, use PSR-14 events and listeners registered in the bootstrap (keep only <delete>)');
}

$acpMenuXml = ROOT . '/acpMenu.xml';
if (\is_file($acpMenuXml) && \str_contains((string)\file_get_contents($acpMenuXml), '<import>')) {
    $report('acpMenu.xml', 'acp-menu', 'imports ACP menu items, register them with the ItemCollecting event (keep only <delete>)');
}

$known = config()['architectureKnown'];
$errors = [];
foreach ($findings as $file => $rules) {
    foreach (\array_unique($rules) as $rule) {
        if (!\in_array($rule, $known[$file] ?? [], true)) {
            $errors[] = $messages["{$file}|{$rule}"];
        }
    }
}
foreach ($known as $file => $rules) {
    foreach ($rules as $rule) {
        if (!\in_array($rule, $findings[$file] ?? [], true)) {
            $errors[] = "tests/lint/config.php: architectureKnown {$file} [{$rule}] no longer applies, remove it";
        }
    }
}

finish($errors, \count($findings) === 0 ? 'no legacy patterns' : \count($known) . ' known');

/**
 * Returns the PHP source without comments and docblocks, so that a rule does not fire on code that is only mentioned.
 */
function withoutComments(string $source): string
{
    $code = '';
    foreach (\token_get_all($source) as $token) {
        if (\is_array($token) && \in_array($token[0], [\T_COMMENT, \T_DOC_COMMENT], true)) {
            continue;
        }
        $code .= \is_array($token) ? $token[1] : $token;
    }

    return $code;
}

/**
 * Returns the body of the method with the given name (without the outer braces) or null if the code has none.
 */
function methodBody(string $code, string $method): ?string
{
    if (!\preg_match('~\bfunction\s+' . \preg_quote($method, '~') . '\s*\([^)]*\)[^{;]*\{~i', $code, $match, \PREG_OFFSET_CAPTURE)) {
        return null;
    }
    $start = $match[0][1] + \strlen($match[0][0]);
    $depth = 1;
    $length = \strlen($code);
    for ($i = $start; $i < $length; $i++) {
        if ($code[$i] === '{') {
            $depth++;
        } elseif ($code[$i] === '}' && --$depth === 0) {
            return \substr($code, $start, $i - $start);
        }
    }

    return \substr($code, $start);
}

/**
 * Tells whether a request parameter or field name holds an object ID (`id`, `productID`).
 */
function isIdName(string $name): bool
{
    return $name === 'id' || \str_ends_with($name, 'ID');
}
