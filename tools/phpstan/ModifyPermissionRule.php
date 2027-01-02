<?php

namespace Tools\PHPStan;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt;
use PhpParser\NodeFinder;
use PHPStan\Analyser\ResultCache\ResultCacheMetaExtension;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Reports a public method of an admin controller that changes data for a user without the modify permission
 *
 * Every public method of a controller is a page that can be opened with its route. A change must not be reached if
 * $this->user->hasPermission('modify', ...) is false: the check has to return, or set an error that the change depends on.
 * startup/permission asks for the same permission if a request sends data, so this is about pages that are opened with a link.
 *
 * @implements Rule<Stmt\Class_>
 */
class ModifyPermissionRule implements ResultCacheMetaExtension, Rule {
	// Functions that change files
	private const FUNCTIONS = ['copy', 'file_put_contents', 'fwrite', 'mkdir', 'move_uploaded_file', 'oc_directory_delete', 'rename', 'rmdir', 'unlink'];

	// The methods of a model that only read. Everything else counts as a change, except for a log file.
	private const READS = '/^(get|is|has|check)/';
	private const LOGS = ['log', 'logger'];

	// Asks for the permission before every page that is opened with data, and before the pages in its list $change
	private const PERMISSION = __DIR__ . '/../../upload/admin/controller/startup/permission.php';

	/**
	 * @var array<string, Stmt\ClassMethod>
	 */
	private array $methods = [];

	/**
	 * @var array<string, array<Expr>> the values that the current method gives to each variable
	 */
	private array $queries = [];

	/**
	 * @var array<string, array<string>> the lists of pages in startup/permission
	 */
	private array $routes = [];

	/**
	 * @var bool if startup/permission asks for the permission when somebody sends data to the current page
	 */
	private bool $post = true;

	/**
	 * @var array<string, bool> the methods that only return true with the permission
	 */
	private array $validations = [];

	/**
	 * @var bool if a return of the current method counts as a change, see getChanges()
	 */
	private bool $returns = false;

	public function getKey(): string {
		return self::class;
	}

	/**
	 * Without this, PHPStan would use the results of an earlier run after a change in this class or in startup/permission
	 */
	public function getHash(): string {
		return hash_file('sha256', __FILE__) . hash_file('sha256', self::PERMISSION);
	}

	public function getNodeType(): string {
		return Stmt\Class_::class;
	}

	public function processNode(Node $node, Scope $scope): array {
		if (!preg_match('#/admin/(controller|model)/(.+)\.php$#', str_replace('\\', '/', $scope->getFile()), $match)) {
			return [];
		}

		$this->methods = [];

		foreach ($node->getMethods() as $method) {
			$this->methods[$method->name->toLowerString()] = $method;
		}

		$errors = [];

		foreach ($node->getMethods() as $method) {
			if ($match[1] === 'model') {
				if (preg_match(self::READS, $method->name->name)) {
					foreach ($this->getChanges($method, []) as [$change, $line]) {
						$errors[] = RuleErrorBuilder::message('The model method ' . $method->name->name . '() calls ' . $change . ', but its name says that it only reads.')
							->identifier('opencart.modifyPermission')
							->line($line)
							->build();
					}
				}

				continue;
			}

			// The framework does not call a method that starts with two underscores
			if (!$method->isPublic() || str_starts_with($method->name->name, '__')) {
				continue;
			}

			// A method that needs parameters is called by an event
			if (array_filter($method->params, static fn (Node\Param $param): bool => !$param->default && !$param->variadic)) {
				continue;
			}

			$page = $match[2] . '/' . $method->name->toLowerString();

			// startup/permission asks for the permission before these pages are opened with a link
			if (in_array($page, $this->getRoutes('change'), true) || in_array($method->name->toLowerString(), ['install', 'uninstall'], true)) {
				continue;
			}

			$this->validations = [];
			$this->post = !in_array($match[2], $this->getRoutes('ignore'), true) && !in_array($page, $this->getRoutes('exclude'), true);

			foreach ($this->getChanges($method, []) as [$change, $line]) {
				$errors[] = RuleErrorBuilder::message('The page ' . $method->name->name . '() calls ' . $change . ' for a user without the modify permission.')
					->identifier('opencart.modifyPermission')
					->line($line)
					->tip('Check $this->user->hasPermission(\'modify\', ...) first, and only make the change if there is no error.')
					->build();
			}
		}

		return $errors;
	}

	/**
	 * Get one of the lists of pages in startup/permission
	 *
	 * @return array<string>
	 */
	private function getRoutes(string $name): array {
		if (!isset($this->routes[$name])) {
			preg_match('/\$' . $name . ' = array\(([^)]+)\)/', (string)file_get_contents(self::PERMISSION), $match);
			preg_match_all("/'([^']+)'/", strtolower($match[1] ?? ''), $routes);

			$this->routes[$name] = $routes[1];
		}

		return $this->routes[$name];
	}

	/**
	 * Get the changes that a method makes without the permission
	 *
	 * @param array<string, true> $parents the methods that lead to this one
	 * @param bool                $returns if a return with something else than false or an error counts as a change, too
	 *
	 * @return array<array{string, int}>
	 */
	private function getChanges(Stmt\ClassMethod $method, array $parents, bool $returns = false): array {
		$parents[$method->name->toLowerString()] = true;

		$errors = [];
		$previous = [$this->queries, $this->returns];

		$this->queries = [];
		$this->returns = $returns;

		foreach ((new NodeFinder())->findInstanceOf($method, Expr\Assign::class) as $assign) {
			if ($assign->var instanceof Expr\Variable && is_string($assign->var->name)) {
				$this->queries[$assign->var->name][] = $assign->expr;
			}
		}

		$changes = $this->getChangesOfList($method->stmts ?? [], $errors, $parents);

		[$this->queries, $this->returns] = $previous;

		return $changes;
	}

	/**
	 * @param array<Node>         $nodes
	 * @param array<string, true> $errors  the variables that have an error if the permission is missing
	 * @param array<string, true> $parents
	 *
	 * @return array<array{string, int}>
	 */
	private function getChangesOfList(array $nodes, array &$errors, array $parents): array {
		$changes = [];

		foreach ($nodes as $node) {
			if ($node instanceof Stmt\If_) {
				$changes = array_merge($changes, $this->getChangesOfNode($node->cond, $errors, $parents));

				if ($this->isDenied($node->cond)) {
					if ($this->isEnd($node->stmts)) {
						return array_merge($changes, $this->getChangesOfList($node->stmts, $errors, $parents));
					}

					$errors += $this->getErrors($node->stmts);
				}

				// The code in this block only runs with the permission
				if (!$this->isAllowed($node->cond, $errors)) {
					$changes = array_merge($changes, $this->getChangesOfList($node->stmts, $errors, $parents));
				}

				foreach ($node->elseifs as $elseif) {
					$changes = array_merge($changes, $this->getChangesOfNode($elseif->cond, $errors, $parents));

					if (!$this->isDenied($node->cond) && !$this->isAllowed($elseif->cond, $errors)) {
						$changes = array_merge($changes, $this->getChangesOfList($elseif->stmts, $errors, $parents));
					}
				}

				if ($node->else && !$this->isDenied($node->cond)) {
					$changes = array_merge($changes, $this->getChangesOfList($node->else->stmts, $errors, $parents));
				}
			} else {
				$changes = array_merge($changes, $this->getChangesOfNode($node, $errors, $parents));

				// An error that is removed again does not stop anything
				if ($node instanceof Stmt\Expression && $node->expr instanceof Expr\Assign && ($node->expr->var instanceof Expr\Variable || $node->expr->var instanceof Expr\PropertyFetch)) {
					$this->removeErrors($node->expr->var, $errors);
				}

				if ($node instanceof Stmt\Unset_) {
					foreach ($node->vars as $var) {
						$this->removeErrors($var, $errors);
					}
				}
			}
		}

		return $changes;
	}

	/**
	 * @param array<string, true> $errors
	 * @param array<string, true> $parents
	 *
	 * @return array<array{string, int}>
	 */
	private function getChangesOfNode(Node $node, array $errors, array $parents): array {
		$changes = [];

		$name = $this->getChange($node);

		if ($this->returns && $node instanceof Stmt\Return_ && $node->expr && !$this->isFalse($node->expr) && !$this->isAllowed($node->expr, $errors)) {
			$name = 'return';
		}

		if ($name) {
			$changes[] = [$name, $node->getStartLine()];
		}

		// Another method of the same class. The changes are reported where it is called.
		if ($node instanceof Expr\MethodCall && $this->isThis($node->var) && $node->name instanceof Identifier) {
			$method = $node->name->toLowerString();

			if (isset($this->methods[$method]) && !isset($parents[$method])) {
				foreach ($this->getChanges($this->methods[$method], $parents) as [$change]) {
					$changes[] = [$change, $node->getStartLine()];
				}
			}
		}

		foreach ($node->getSubNodeNames() as $key) {
			$child = $node->$key;

			if ($child instanceof Node) {
				$changes = array_merge($changes, $this->getChangesOfNode($child, $errors, $parents));
			} elseif (is_array($child)) {
				$inner = $errors;

				$changes = array_merge($changes, $this->getChangesOfList(array_filter($child, static fn ($value): bool => $value instanceof Node), $inner, $parents));
			}
		}

		return $changes;
	}

	/**
	 * Get the name of a call that changes data
	 */
	private function getChange(Node $node): string {
		if ($node instanceof Expr\FuncCall && $node->name instanceof Name) {
			$function = $node->name->toLowerString();
			$mode = $function === 'fopen' && isset($node->getArgs()[1]) ? $node->getArgs()[1]->value : null;

			if (in_array($function, self::FUNCTIONS, true) || ($mode && (!$mode instanceof String_ || !in_array($mode->value, ['r', 'rb'], true)))) {
				return $function . '()';
			}
		}

		if (!$node instanceof Expr\MethodCall || !$node->var instanceof Expr\PropertyFetch || !$this->isThis($node->var->var) || !$node->var->name instanceof Identifier) {
			return '';
		}

		$object = $node->var->name->name;
		$method = $node->name instanceof Identifier ? $node->name->name : '{...}';

		// Creating a thumbnail is not a change either
		if (str_starts_with($object, 'model_') && !preg_match(self::READS, $method) && !in_array($method, self::LOGS, true) && ($object !== 'model_tool_image' || $method !== 'resize')) {
			return $object . '->' . $method . '()';
		}

		if ($object === 'db' && $method === 'query') {
			if (!$node->getArgs() || !$this->isRead($node->getArgs()[0]->value)) {
				return 'db->query()';
			}
		}

		return '';
	}

	/**
	 * Check if a query only reads. If it is in a variable, this looks at every value that the method gives to it.
	 */
	private function isRead(Expr $sql): bool {
		while ($sql instanceof Expr\BinaryOp\Concat) {
			$sql = $sql->left;
		}

		if ($sql instanceof Expr\Variable && is_string($sql->name)) {
			$queries = $this->queries[$sql->name] ?? [];

			foreach ($queries as $query) {
				if ($query instanceof Expr\Variable || !$this->isRead($query)) {
					return false;
				}
			}

			return (bool)$queries;
		}

		return $sql instanceof String_ && preg_match('/^\s*(SELECT|SHOW)\s/i', $sql->value);
	}

	/**
	 * Check if a condition is always true without the permission
	 */
	private function isDenied(Expr $expr): bool {
		if ($expr instanceof Expr\BinaryOp\BooleanOr) {
			return $this->isDenied($expr->left) || $this->isDenied($expr->right);
		}

		if ($expr instanceof Expr\Empty_) {
			return $this->isPost($expr->expr);
		}

		return $expr instanceof Expr\BooleanNot && ($this->isPermission($expr->expr) || $this->isPost($expr->expr) || $this->isValidation($expr->expr));
	}

	/**
	 * Check if a condition is never true without the permission
	 *
	 * @param array<string, true> $errors
	 */
	private function isAllowed(Expr $expr, array $errors): bool {
		if ($expr instanceof Expr\BinaryOp\BooleanAnd) {
			return $this->isAllowed($expr->left, $errors) || $this->isAllowed($expr->right, $errors);
		}

		if ($expr instanceof Expr\BooleanNot || $expr instanceof Expr\Empty_) {
			$var = $expr->expr instanceof Expr\Isset_ && count($expr->expr->vars) === 1 ? $expr->expr->vars[0] : $expr->expr;

			if (isset($errors[$this->getName($var)])) {
				return true;
			}
		}

		return $this->isPermission($expr) || $this->isPost($expr) || $this->isValidation($expr);
	}

	/**
	 * Check if a condition is only true for a request that sends data. startup/permission asks for the modify permission for
	 * every such request.
	 */
	private function isPost(Expr $expr): bool {
		if (!$this->post) {
			return false;
		}

		if ($expr instanceof Expr\BinaryOp\Equal || $expr instanceof Expr\BinaryOp\Identical) {
			return $expr->right instanceof String_ && $expr->right->value === 'POST'
				&& $expr->left instanceof Expr\ArrayDimFetch && $expr->left->dim instanceof String_ && $expr->left->dim->value === 'REQUEST_METHOD';
		}

		if ($expr instanceof Expr\BooleanNot && $expr->expr instanceof Expr\Empty_) {
			return $this->isPost($expr->expr->expr);
		}

		if ($expr instanceof Expr\Isset_) {
			return (bool)array_filter($expr->vars, fn (Expr $var): bool => $this->isPost($var));
		}

		if ($expr instanceof Expr\FuncCall && $expr->name instanceof Name && in_array($expr->name->toLowerString(), ['is_array', 'is_numeric'], true) && $expr->getArgs()) {
			return $this->isPost($expr->getArgs()[0]->value);
		}

		if ($expr instanceof Expr\Variable && is_string($expr->name) && $expr->name !== '_POST') {
			$values = $this->queries[$expr->name] ?? [];

			return $values && !array_filter($values, fn (Expr $value): bool => $value instanceof Expr\Variable || !$this->isPost($value));
		}

		while ($expr instanceof Expr\ArrayDimFetch) {
			$expr = $expr->var;
		}

		if ($expr instanceof Expr\Variable) {
			return $expr->name === '_POST';
		}

		return $expr instanceof Expr\PropertyFetch && $expr->name instanceof Identifier && in_array($expr->name->name, ['files', 'post'], true) && $this->getName($expr->var) === '$this->request';
	}

	/**
	 * Check if an expression calls a method of this class that only returns true with the permission, such as validateForm()
	 */
	private function isValidation(Expr $expr): bool {
		if (!$expr instanceof Expr\MethodCall || !$this->isThis($expr->var) || !$expr->name instanceof Identifier) {
			return false;
		}

		$name = $expr->name->toLowerString();

		if (!isset($this->validations[$name])) {
			$this->validations[$name] = false;

			if (isset($this->methods[$name])) {
				$this->validations[$name] = !in_array('return', array_column($this->getChanges($this->methods[$name], [], true), 0), true);
			}
		}

		return $this->validations[$name];
	}

	private function isPermission(Expr $expr): bool {
		return $expr instanceof Expr\MethodCall
			&& $expr->name instanceof Identifier && $expr->name->toLowerString() === 'haspermission'
			&& $expr->var instanceof Expr\PropertyFetch && $this->isThis($expr->var->var) && $expr->var->name instanceof Identifier && $expr->var->name->name === 'user'
			&& count($expr->getArgs()) === 2 && $expr->getArgs()[0]->value instanceof String_ && $expr->getArgs()[0]->value->value === 'modify';
	}

	/**
	 * @param array<Stmt> $stmts
	 */
	private function isEnd(array $stmts): bool {
		$last = end($stmts);

		// A redirect ends the request
		if ($last instanceof Stmt\Expression && $last->expr instanceof Expr\MethodCall && $last->expr->name instanceof Identifier && $last->expr->name->name === 'redirect' && $this->getName($last->expr->var) === '$this->response') {
			return true;
		}

		return $last instanceof Stmt\Return_ || ($last instanceof Stmt\Expression && ($last->expr instanceof Expr\Throw_ || $last->expr instanceof Expr\Exit_));
	}

	/**
	 * Get the variables that a check fills with an error, such as $json and $json['error']
	 *
	 * @param array<Stmt> $stmts
	 *
	 * @return array<string, true>
	 */
	private function getErrors(array $stmts): array {
		$errors = [];

		foreach ($stmts as $stmt) {
			if ($stmt instanceof Stmt\Expression && $stmt->expr instanceof Expr\Assign) {
				$var = $stmt->expr->var;

				$errors[$this->getName($var)] = true;

				while ($var instanceof Expr\ArrayDimFetch) {
					$var = $var->var;

					$errors[$this->getName($var)] = true;
				}
			}
		}

		unset($errors['']);

		return $errors;
	}

	/**
	 * @param array<string, true> $errors
	 */
	private function removeErrors(Expr $var, array &$errors): void {
		// If the key is not known, it can be any key
		while (!$this->getName($var) && $var instanceof Expr\ArrayDimFetch) {
			$var = $var->var;
		}

		$name = $this->getName($var);

		foreach (array_keys($errors) as $error) {
			if ($error === $name || str_starts_with($error, $name . '[') || str_starts_with($name, $error . '[')) {
				unset($errors[$error]);
			}
		}
	}

	/**
	 * Get a name for a variable, or for a constant key of it
	 */
	private function getName(Node $node): string {
		if ($node instanceof Expr\Variable && is_string($node->name)) {
			return '$' . $node->name;
		}

		if ($node instanceof Expr\PropertyFetch && $this->isThis($node->var) && $node->name instanceof Identifier) {
			return '$this->' . $node->name->name;
		}

		if ($node instanceof Expr\ArrayDimFetch && $node->dim instanceof String_ && $this->getName($node->var)) {
			return $this->getName($node->var) . '[' . $node->dim->value . ']';
		}

		return '';
	}

	private function isFalse(Expr $expr): bool {
		return $expr instanceof Expr\ConstFetch && $expr->name->toLowerString() === 'false';
	}

	private function isThis(Expr $expr): bool {
		return $expr instanceof Expr\Variable && $expr->name === 'this';
	}
}
