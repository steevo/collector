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
 * Recherche générale d'une liste d'objets : plusieurs mots, dans tous les champs.
 *
 * Un objet répond si chaque mot se trouve dans l'un de ses champs, pas forcément le même :
 * « 205 rouge norev » → type, couleur et fabricant. Entre guillemets, les mots sont cherchés
 * ensemble, dans cet ordre : « "tour de corse" norev ».
 * Une fraction est trouvée avec ou sans espace : « 1/43 » répond aussi à « 1/ 43 ».
 */
abstract class SearchWords
{
	/** Au-delà, les mots suivants sont ignorés : chacun est cherché dans tous les champs */
	private const MAX = 10;

	/**
	 * Mots et expressions d'une recherche, sans doublon.
	 *
	 * @param   mixed  $search  Texte saisi
	 *
	 * @return  string[]
	 */
	public static function parse($search): array
	{
		$search = is_scalar($search) ? trim((string) $search) : '';
		$search = preg_replace('~(?<=\d)\s*/\s*(?=\d)~', '/', $search);
		$found  = preg_match_all('/"([^"]+)"|«([^»]+)»|“([^”]+)”|([^\s\x{A0}\x{202F}]+)/u', $search, $matches, PREG_SET_ORDER);
		$words  = [];

		if ($found === false) {
			// Texte mal encodé : cherché tel quel
			return [$search];
		}

		foreach ($matches as $match) {
			// Un guillemet resté seul ne fait pas partie du mot
			$word = preg_replace('/^[\s\x{A0}\x{202F}"«»“”]+|[\s\x{A0}\x{202F}"«»“”]+$/u', '', end($match));

			if ($word !== '') {
				$words[mb_strtolower($word)] = $word;
			}
		}

		return array_slice(array_values($words), 0, self::MAX);
	}

	/**
	 * Ajoute à une requête la condition de la recherche.
	 *
	 * @param   object            $query    Requête où les champs ont déjà été ajoutés (setQuery)
	 * @param   CollectorField[]  $fields   Champs de la collection
	 * @param   mixed             $search   Texte saisi
	 * @param   string[]          $columns  Autres colonnes où chercher
	 *
	 * @return  boolean  Y a-t-il quelque chose à chercher ?
	 */
	public static function apply(&$query, array $fields, $search, array $columns = []): bool
	{
		$words = self::parse($search);

		foreach ($words as $word) {
			$where = [];

			foreach (self::spellings($word) as $text) {
				foreach ($fields as $field) {
					$where[] = $field->getSearchWhereClause($query, $text);
				}

				foreach ($columns as $column) {
					$where[] = $column . ' LIKE ' . $query->quote('%' . $query->escape($text, true) . '%', false);
				}
			}

			$where = array_filter($where);
			$query->where($where ? '(' . implode(' OR ', $where) . ')' : '0 = 1');
		}

		return (bool) $words;
	}

	/**
	 * Écritures possibles d'un mot : les fractions avec ou sans espace.
	 *
	 * @return  string[]
	 */
	private static function spellings(string $word): array
	{
		return array_unique([
			$word,
			preg_replace('~(?<=\d)/(?=\d)~', '/ ', $word),
			preg_replace('~(?<=\d)/(?=\d)~', ' / ', $word),
		]);
	}
}
