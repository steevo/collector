<?php
/**
 * Joomla! component Collector
 *
 * @package     Collector
 * @copyright   Copyright (C) 2010 - 2026 Philippe Ousset. All rights reserved.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Steevo\Component\Collector\Administrator\Classes;

defined('_JEXEC') or die;

/**
 * Valeurs de listes prédéfinies enregistrées dans un champ d'objet (ou une correspondance d'import).
 *
 * Une valeur : son id (« 314 »). Plusieurs, pour un champ qui l'autorise : les ids séparés par
 * des virgules, dans l'ordre choisi (« 1447,372 »).
 */
abstract class DefinedValues
{
	public const SEPARATOR = ',';

	/** La valeur ne contient-elle que des ids (un ou plusieurs) ? */
	public static function isIds($value): bool
	{
		return is_scalar($value) && preg_match('/^\s*\d+(\s*,\s*\d+)*\s*$/', (string) $value) === 1;
	}

	/**
	 * Ids contenus dans une valeur, sans doublon ni valeur vide (« », « 0 »).
	 *
	 * @param   mixed  $value  « 1447,372 », ou tableau d'ids (formulaire)
	 *
	 * @return  int[]
	 */
	public static function ids($value): array
	{
		if (!is_array($value)) {
			$value = self::isIds($value) ? explode(self::SEPARATOR, (string) $value) : [];
		}

		return array_values(array_unique(array_filter(
			array_map(fn ($id) => is_scalar($id) ? (int) $id : 0, $value),
			fn ($id) => $id > 0
		)));
	}

	/** Valeur à enregistrer pour ces ids */
	public static function join(array $ids): string
	{
		return implode(self::SEPARATOR, self::ids($ids));
	}

	/**
	 * Remplace des ids dans une valeur ('' : l'id est retiré).
	 *
	 * @param   mixed  $value
	 * @param   array  $map    [ancien id => nouvel id ou '']
	 *
	 * @return  string|null  Nouvelle valeur, null si elle ne contient aucun de ces ids
	 */
	public static function replace($value, array $map): ?string
	{
		$ids = self::ids($value);

		if (!array_intersect($ids, array_keys($map))) {
			return null;
		}

		return self::join(array_map(fn ($id) => $map[$id] ?? $id, $ids));
	}

	/** Condition SQL : la colonne contient l'un de ces ids */
	public static function condition(string $column, array $ids): string
	{
		$ids = self::ids($ids);

		if (!$ids) {
			return '0 = 1';
		}

		return '(' . implode(' OR ', array_map(fn ($id) => "FIND_IN_SET('" . $id . "', " . $column . ') > 0', $ids)) . ')';
	}
}
