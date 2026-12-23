<?php

namespace Tools\PHPStan;

use PhpParser\Node\Expr;
use PhpParser\Node\Identifier;
use PhpParser\Node\InterpolatedStringPart;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\InterpolatedString;
use PhpParser\Node\Scalar\String_;
use PHPStan\Analyser\Scope;
use PHPStan\Type\Accessory\AccessoryLiteralStringType;
use PHPStan\Type\BooleanType;
use PHPStan\Type\ExpressionTypeResolverExtension;
use PHPStan\Type\FloatType;
use PHPStan\Type\IntegerType;
use PHPStan\Type\IntersectionType;
use PHPStan\Type\NullType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\StringType;
use PHPStan\Type\Type;
use PHPStan\Type\UnionType;

/**
 * Decides which values can be part of an SQL query: constants, numbers, and what $this->db->escape() returns if it is
 * between quotes. PHPStan has the type "literal-string" for a string that consists of constants only. This gives the same
 * type to a string that is built from these values, so PHPStan can follow it through variables and arrays.
 */
class SafeSqlTypeExtension implements ExpressionTypeResolverExtension {
	public function getType(Expr $expr, Scope $scope): ?Type {
		if ($expr instanceof Expr\AssignOp\Concat) {
			$safe = $scope->getType($expr->var)->isLiteralString()->yes() && self::isSafeText($expr->expr, $scope);
		} elseif ($expr instanceof Expr\BinaryOp\Concat || $expr instanceof InterpolatedString) {
			$safe = self::isSafeText($expr, $scope);
		} else {
			$safe = $this->isListOfNumbers($expr, $scope);
		}

		return $safe ? new IntersectionType([new StringType(), new AccessoryLiteralStringType()]) : null;
	}

	private function isListOfNumbers(Expr $expr, Scope $scope): bool {
		if (!$expr instanceof Expr\FuncCall || !$expr->name instanceof Name || $expr->name->toLowerString() !== 'implode' || $expr->isFirstClassCallable() || count($expr->getArgs()) !== 2) {
			return false;
		}

		$array = $scope->getType($expr->getArgs()[1]->value);

		return $scope->getType($expr->getArgs()[0]->value)->isLiteralString()->yes() && $array->isArray()->yes() && self::isNumber($array->getIterableValueType());
	}

	/**
	 * Find the parts of a string that are not safe in a query
	 *
	 * @param ?string $quote is set to the quote that is still open at the end, or to null if that is not known
	 *
	 * @return array<Expr>
	 */
	public static function getUnsafeParts(Expr $expr, Scope $scope, ?string &$quote = ''): array {
		$unsafe = [];
		$quote = '';

		foreach (self::getParts($expr) as $part) {
			if (is_string($part)) {
				$quote = self::getOpenQuote($part, $quote);
			} elseif (!self::isSafe($part, $scope, $quote)) {
				$unsafe[] = $part;
			} elseif (self::hasQuote($part, $scope)) {
				$quote = null;
			}
		}

		return $unsafe;
	}

	/**
	 * A string with an open quote is not safe, because it changes what is between quotes in the rest of the query
	 */
	private static function isSafeText(Expr $expr, Scope $scope): bool {
		return !self::getUnsafeParts($expr, $scope, $quote) && $quote === '';
	}

	public static function isDbCall(Expr $expr, string $method, Scope $scope): bool {
		if (!$expr instanceof Expr\MethodCall || !$expr->name instanceof Identifier || $expr->name->toLowerString() !== $method) {
			return false;
		}

		// Some classes only say that their database is an object
		if ($expr->var instanceof Expr\PropertyFetch && $expr->var->name instanceof Identifier && $expr->var->name->name === 'db') {
			return true;
		}

		$type = $scope->getType($expr->var);

		return (new ObjectType('Opencart\System\Library\DB'))->isSuperTypeOf($type)->yes() || (new ObjectType('DB'))->isSuperTypeOf($type)->yes();
	}

	public static function isNumber(Type $type): bool {
		return (new UnionType([new IntegerType(), new FloatType(), new BooleanType(), new NullType()]))->isSuperTypeOf($type)->yes();
	}

	/**
	 * Split a string into constant text and expressions
	 *
	 * @return array<Expr|string>
	 */
	private static function getParts(Expr $expr): array {
		if ($expr instanceof Expr\BinaryOp\Concat) {
			return array_merge(self::getParts($expr->left), self::getParts($expr->right));
		}

		if ($expr instanceof InterpolatedString) {
			$parts = [];

			foreach ($expr->parts as $part) {
				$parts = array_merge($parts, $part instanceof InterpolatedStringPart ? [$part->value] : self::getParts($part));
			}

			return $parts;
		}

		return [$expr instanceof String_ ? $expr->value : $expr];
	}

	private static function isSafe(Expr $expr, Scope $scope, ?string $quote): bool {
		if ($expr instanceof Expr\Ternary && $expr->if) {
			return self::isSafe($expr->if, $scope, $quote) && self::isSafe($expr->else, $scope, $quote);
		}

		if (self::isDbCall($expr, 'escape', $scope)) {
			return (bool)$quote;
		}

		// PHPStan does not know the constants of config.php
		if ($expr instanceof Expr\ConstFetch || $expr instanceof Expr\ClassConstFetch) {
			return true;
		}

		$type = $scope->getType($expr);

		return $type->isLiteralString()->yes() || self::isNumber($type);
	}

	/**
	 * Check if a constant that is not written in the string itself, such as the value of a variable, has an open quote
	 */
	private static function hasQuote(Expr $expr, Scope $scope): bool {
		if ($expr instanceof Expr\Ternary && $expr->if) {
			return self::hasQuote($expr->if, $scope) || self::hasQuote($expr->else, $scope);
		}

		foreach ($scope->getType($expr)->getConstantStrings() as $string) {
			if (self::getOpenQuote($string->getValue(), '') !== '') {
				return true;
			}
		}

		return false;
	}

	/**
	 * Get the quote that is still open at the end of a text, or an empty string
	 */
	private static function getOpenQuote(string $text, ?string $quote): ?string {
		if ($quote === null) {
			return null;
		}

		for ($i = 0; $i < strlen($text); $i++) {
			if ($quote && $text[$i] === '\\') {
				$i++;
			} elseif ($text[$i] === $quote) {
				$quote = '';
			} elseif (!$quote && ($text[$i] === "'" || $text[$i] === '"')) {
				$quote = $text[$i];
			}
		}

		return $quote;
	}
}
