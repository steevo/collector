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

use Joomla\CMS\Factory;
use Joomla\CMS\Form\Field\ListField;
use Joomla\Database\DatabaseInterface;
use Joomla\Registry\Registry;
use Steevo\Component\Collector\Administrator\Classes\DefinedValues;

defined('_JEXEC') or die;


/**
 * Form Field class for the Collector.
 *
 * @package		Collector
 */
class CollectorDefineField extends ListField
{
	protected $type = 'CollectorDefine';

	/** Champ à plusieurs valeurs : la valeur enregistrée (« 1447,372 ») devient la liste des ids */
	public function setup(\SimpleXMLElement $element, $value, $group = null)
	{
		if ((string) $element['multiple'] === 'true')
		{
			$value = DefinedValues::ids($value);
		}

		return parent::setup($element, $value, $group);
	}

	/** Plusieurs valeurs : enregistrées sous la forme « 1447,372 » */
	public function filter($value, $group = null, ?Registry $input = null)
	{
		if ($this->multiple)
		{
			return DefinedValues::join(DefinedValues::ids($value));
		}

		return parent::filter($value, $group, $input);
	}

	protected function getInput()
	{
		$html = parent::getInput();

		// Le navigateur n'envoie rien quand plus aucune valeur n'est choisie : ce champ caché vide alors le champ
		if ($this->multiple && !$this->disabled && !$this->readonly)
		{
			$name = preg_replace('/\[\]$/', '', $this->name);
			$html = '<input type="hidden" name="' . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . '" value="">' . $html;
		}

		return $html;
	}
	
	protected function getOptions()
	{
		// Get a handle to the Joomla! application object
		$application = Factory::getApplication();

		// Get defined Id
		$defined = $this->element['list'];
		
		// Create a new query object.
		$db = Factory::getContainer()->get(DatabaseInterface::class);
		$query = $db->getQuery(true);
		
		// Select the required fields from the table.
		$query = $db->getQuery(true)
			->select('c.id AS value, c.content AS text, c.level')
			->from('#__collector_defined_content AS c')
			->join('LEFT', $db->quoteName('#__collector_defined_content') . ' AS b ON c.lft > b.lft AND c.rgt < b.rgt')
			->where('c.defined = ' . $db->quote($defined));
		
		$query->group('c.id, c.content, c.level, c.lft, c.rgt, c.defined, c.parent_id')
			->order('c.lft ASC');
		
		// Get the options.
		$db->setQuery( $query );
		
		try
		{
			$options = $db->loadObjectList();
		}
		catch (RuntimeException $e)
		{
			$application->enqueueMessage($e->getMessage(),'warning');
		}

		// Pad the option text with spaces using depth level as a multiplier.
		for ($i = 0, $n = count($options); $i < $n; $i++)
		{
			$options[$i]->text = str_repeat('- ', $options[$i]->level-1) . $options[$i]->text;
		}
		
		if ($this->multiple)
		{
			// Les valeurs choisies d'abord, dans leur ordre : il est conservé à l'enregistrement
			$order = array_flip((array) $this->value);
			usort($options, fn($a, $b) => ($order[$a->value] ?? PHP_INT_MAX) <=> ($order[$b->value] ?? PHP_INT_MAX));

			return $options;
		}

		array_unshift($options,array('value' => 0, 'text' => ''));
		
		return $options;
	}
}