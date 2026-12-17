<?php
/**
 * Joomla! 3.0 component Collector
 *
 * @package 	Collector
 * @copyright   Copyright (C) 2010 - 2020 Philippe Ousset. All rights reserved.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 *
 * Collector is a Multi Purpose Listing Tool.
 * Originaly developped to list Collections
 * it can be used for several purpose.
 */

namespace Steevo\Component\Collector\Administrator\Field;

use Joomla\CMS\Form\Field\CalendarField;
use Joomla\Registry\Registry;
use DateTime;

defined('_JEXEC') or die;


/**
 * Form Field class for the Collector.
 *
 * Une date de Collector est une date de calendrier (année de fabrication, millésime…) :
 * - aucune conversion de fuseau horaire, ni à l'affichage ni à l'enregistrement
 *   (sinon minuit à Paris devient 23:00 la veille et l'année recule d'un an) ;
 * - valeurs anciennes réduites à l'année (« 2003 ») lues comme le 1er janvier de cette année ;
 * - valeur qui n'est pas une date (« 196* », « 1er trimestre 2011 ») : laissée telle quelle
 *   dans une zone de texte, pour ne pas la perdre à l'enregistrement.
 *
 * @package		Collector
 */
class CollectorDateField extends CalendarField
{
	protected $type = 'CollectorDate';

	/** Formats reconnus d'une valeur enregistrée ou saisie, du plus précis au moins précis */
	private const FORMATS = ['Y-m-d H:i:s', 'Y-m-d H:i', 'Y-m-d', 'Y'];

	protected function getInput()
	{
		// Pas de conversion de fuseau horaire (voir la classe)
		$this->filter = 'RAW';

		$raw = trim((string) $this->value);

		if (self::isEmptyDate($raw)) {
			$this->value = '';
			return parent::getInput();
		}

		$date = self::parseDate($raw);

		if ($date === null) {
			return $this->getTextInput($raw);
		}

		$this->value = $date->format('Y-m-d H:i:s');

		return parent::getInput();
	}

	/**
	 * Valeur enregistrée : date au format de la base, sans conversion de fuseau horaire ;
	 * une valeur qui n'est pas une date est gardée telle quelle.
	 */
	public function filter($value, $group = null, ?Registry $input = null)
	{
		$value = trim((string) $value);

		if (self::isEmptyDate($value)) {
			return '';
		}

		$date = self::parseDate($value);

		return $date === null ? $value : $date->format('Y-m-d H:i:s');
	}

	private static function isEmptyDate(string $value): bool
	{
		return $value === '' || str_starts_with($value, '0000-00-00');
	}

	/**
	 * Date lue dans l'un des formats reconnus, ou null.
	 * Les parties absentes valent le début de la période (1er janvier, minuit),
	 * jamais la date ou l'heure du jour.
	 */
	private static function parseDate(string $value): ?DateTime
	{
		foreach (self::FORMATS as $format) {
			$date = DateTime::createFromFormat('!' . $format, $value);

			if ($date !== false && $date->format($format) === $value) {
				return $date;
			}
		}

		return null;
	}

	/** Zone de texte simple pour une valeur qui n'est pas une date */
	private function getTextInput(string $value): string
	{
		return '<input type="text" class="form-control" name="' . $this->name . '" id="' . $this->id . '"'
			. ' value="' . htmlspecialchars($value, ENT_COMPAT, 'UTF-8') . '"'
			. ($this->readonly ? ' readonly' : '') . ($this->disabled ? ' disabled' : '')
			. ($this->required ? ' required' : '') . '>';
	}
}
