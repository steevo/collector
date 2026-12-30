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

namespace Steevo\Component\Collector\Administrator\Classes\Field\Image;

use Steevo\Component\Collector\Administrator\Classes\CollectorField;
use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseInterface;
use Joomla\Filesystem\File;
use Joomla\Input\Input;

defined('_JEXEC') or die;

/**
 * Field Image class
 *
 * @package	Collector
 */
class CollectorFieldImage extends CollectorField
{
	/**
	 * type
	 * 
	 * @var string
	 */
	public $type = 'image';
	
	/**
	 * make link
	 * 
	 * @var boolean
	 */
	public $makeLink = false;
	
	/**
	 * type
	 * 
	 * @var string
	 */
	public $directory = '';
	
	/**
	 * Object constructor to set field
	 *
	 * Can be overloaded/supplemented by the child class
	 *
	 * @access	protected
	 * @param	int								$collection	Collection Id
	 * @param	object TableCollector_fields	$field		TableCollector_fields object
	 * @param	int								$item		Item Id
	 */
	function __construct( $collection, $field, $item = 0 )
	{
		// Initialisation
		$this->_collection = $collection;
		$this->_item = $item;
		$this->_field = $field;
		
		// Relatif au dossier images (com_media), comme FilesModel : images/collector/collections/{id}
		$this->directory = 'collector/collections/' . (int) $collection;
	}
	
	/**
	 * Gets the field attributes for the form definition
	 *
	 * @return string
	 */
	function getFieldAttributes($attributes = array())
	{
		$attributes = array(
			'directory'		=> $this->directory,
			'size'			=> "60",
			// Envoi d'une image par un membre sans accès aux médias (CollectorImageField)
			'fieldid'		=> (int) $this->_field->id
		);
		
		return parent::getFieldAttributes($attributes);
	}
	
	/**
	 * Image envoyée depuis le formulaire (« action » : upload), ou retirée (remove).
	 *
	 * L'image envoyée juste avant pour ce champ, puis remplacée ou retirée, est supprimée du serveur. Seules le
	 * sont les images envoyées pendant cette session, et qu'aucune version d'objet n'utilise.
	 */
	public function formRequest(Input $input): array
	{
		$session = Factory::getApplication()->getSession();
		$sent    = (array) $session->get('com_collector.image_uploads', []);
		$result  = [];

		if ($input->getCmd('action') !== 'remove') {
			$path   = ImageUpload::store($input->files->get('file', null, 'raw'), 'images/' . $this->directory . '/envois');
			$sent[] = $path;
			$result = ['path' => $path, 'url' => Uri::root(true) . '/' . $path];
		}

		$previous = $input->getString('previous', '');

		if (\in_array($previous, $sent, true) && !$this->isUsed($previous)) {
			File::delete(JPATH_ROOT . '/' . $previous);
			$sent = array_diff($sent, [$previous]);
		}

		$session->set('com_collector.image_uploads', array_values($sent));

		return $result;
	}

	/**
	 * Une version d'objet de la collection utilise-t-elle cette image, dans ce champ ?
	 */
	private function isUsed(string $path): bool
	{
		$db = Factory::getContainer()->get(DatabaseInterface::class);

		return (bool) $db->setQuery(
			$db->getQuery(true)
				->select('COUNT(*)')
				->from($db->quoteName('#__collector_items_history_' . (int) $this->_collection))
				->where($db->quoteName($this->_field->tablecolumn) . ' LIKE ' . $db->quote($db->escape($path, true) . '%', false))
		)->loadResult();
	}
	
	/**
	 * Method to display field
	 *
	 * Can be overloaded/supplemented by the child class
	 *
	 * @param	string					$value		Field value
	 * @param	boolean					$listing	
	 * @param	JRegistry object		$params
	 */
	function display($value,$listing=true,$params=array(),$itemId=0)
	{
		// Valeurs : chemin du champ Média de Joomla (éventuellement suivi de #joomlaImage://…).
		// Une valeur de Joomla 3 pas encore convertie (« chemin|titre|alt|… ») se lit par son chemin.
		$path = static fn ($v) => explode('|', (string) $v)[0];

		// image de substitution
		$imagedefault = HTMLHelper::cleanImageURL($path($this->_field->attribs['default'] ?? ''));
		$imagedefaultUrl = $imagedefault->url;

		if ($path($value) === '' && !$params->get('show_emptyfield')) {
			return false;
		}
		$imageInfos = HTMLHelper::cleanImageURL($path($value));
		$imageUrl = $imageInfos->url;
		$imagePath = $imageUrl;
		$imageName = basename(JPATH_SITE.'/'.$imagePath);
		// Champs créés avant la 0.9.0 : leurs attributs ne contiennent pas ces réglages, on reprend les valeurs par défaut de field.xml
		$attribs = (array) $this->_field->attribs + array(
			'imgdesc'          => '',
			'imgtitle'         => '',
			'maxwidthlisting'  => 100,
			'maxheightlisting' => 80,
			'maxwidth'         => 500,
			'maxheight'        => 400,
		);
		$imageDesc = $attribs['imgdesc'];
		$imageTitle = $attribs['imgtitle'];
		if ($listing == true)
		{
			$largeurmax = (int) $attribs['maxwidthlisting'] ?: 100;
			$hauteurmax = (int) $attribs['maxheightlisting'] ?: 80;
		}
		else
		{
			$largeurmax = (int) $attribs['maxwidth'] ?: 500;
			$hauteurmax = (int) $attribs['maxheight'] ?: 400;
		}
		
		$image = '';

		if ($imageUrl == '')
		{
			$image=JPATH_SITE.'/'.$imagedefaultUrl; // adresse de l'image
			// $image=JPATH_SITE.'/components/com_collector/assets/images/camera.png'; // adresse de l'image
			$URLimage='./'.$imagedefaultUrl; // adresse de l'image
		}
		else
		{
			$image=JPATH_SITE.'/'.$imageUrl; // adresse de l'image
			if (!file_exists($image)) {
				$image=JPATH_SITE.'/'.$imagedefaultUrl; // adresse de l'image
				$URLimage='./'.$imagedefaultUrl; // adresse de l'image
			} else {
				$URLimage='./'.$imageUrl; // adresse de l'image
			}
		}

		$taille = is_file($image) ? getimagesize($image) : false;
		// image illisible ou absente : on affiche le cadre aux dimensions maximales
		$largeur = $taille ? $taille[0] : $largeurmax;
		$hauteur = $taille ? $taille[1] : $hauteurmax;
		
		if ( ($hauteur/$hauteurmax) < ($largeur/$largeurmax) )
		{
			if ($largeur < $largeurmax)
			{
				$size= 'width:'.$largeur.'px;';
			}
			else
			{
				$size= 'width:'.$largeurmax.'px;';
			}
		}
		else
		{
			if ($hauteur < $hauteurmax)
			{
				$size= 'height:'.$hauteur.'px;';
			}
			else
			{
				$size= 'height:'.$hauteurmax.'px;';
			}
		}
		
		$valign = 'vertical-align:middle;cursor:pointer;';
		$style = ' style="' . $size . $valign . '"';
		
		// $return = '<a data-bs-toggle="modal" data-bs-target="#'.$this->_item.'-'.$this->_field->id.'"  />';
		$return = '';
		$return .= '<img data-bs-toggle="modal" data-bs-target="#'.$itemId.'-'.$this->_field->id.'" alt="'.$imageDesc.'" title="'.$imageTitle.'" align="middle" border="1" src="'.$URLimage.'" '.$style.' />';
		$return .= $this->renderModal($itemId.'-'.$this->_field->id, $URLimage, $largeur, $hauteur, $imageDesc, $imageTitle);
		return parent::display($return,$listing,$params,$itemId);
	}
	
	/**
	 * Fenêtre de l'image agrandie, aux dimensions de l'image : la plus grande possible sans dépasser
	 * l'écran ni sa taille réelle (une petite image est agrandie jusqu'à deux fois, dans la limite de 600 px).
	 *
	 * La classe « collector-modal » (theme.css) annule la mise en page que le template du site donne
	 * à toutes les fenêtres. Les dimensions sont dans le HTML : elles servent aussi dans l'administration
	 * et n'attendent pas le chargement de l'image.
	 */
	private function renderModal(string $id, string $url, int $width, int $height, string $desc, string $title): string
	{
		$width  = max(1, $width);
		$height = max(1, $height);
		$size   = 'width:min(' . max($width, min(2 * $width, 600)) . 'px, 100vw - 3rem, (100vh - 5rem) * ' . round($width / $height, 4) . ');'
			. 'height:auto;max-width:none;max-height:none;display:block;';

		return '<div id="' . $id . '" class="modal fade collector-modal" tabindex="-1" aria-hidden="true">'
			. '<div class="modal-dialog modal-dialog-centered" style="width:fit-content;max-width:none;margin-left:auto;margin-right:auto;">'
			. '<div class="modal-content" style="width:auto;">'
			. '<div class="modal-body" style="padding:.5rem;">'
			. '<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="' . Text::_('JCLOSE') . '"'
			. ' style="position:absolute;top:1rem;right:1rem;z-index:1;padding:.5rem;background-color:#fff;opacity:.85;"></button>'
			. '<img alt="' . $desc . '" title="' . $title . '" src="' . $url . '" style="' . $size . '" />'
			. '</div></div></div></div>';
	}

	/**
	 * Affichage pour le contexte de comparaison de versions.
	 *
	 * Correctifs par rapport à display() :
	 *  1. URL absolue (évite le chemin relatif ./ cassé depuis la popup admin)
	 *  2. ID de modal unique par colonne (v1/v2) pour éviter la collision
	 *  3. Dimensions CSS (max-width/max-height) sans getimagesize() fragile
	 *  4. Badge "modifié" si les deux valeurs diffèrent
	 */
	function displayComparison($value, $otherValue = null, $side = 'v1')
	{
		if ($value === '' || $value === null) {
			return false;
		}
 
		$parts   = explode('|', (string) $value);
		$rawPath = trim($parts[0]);
 
		if ($rawPath === '') {
			return false;
		}
 
		// URL absolue : corrige le chemin relatif depuis la popup en espace admin
		$imageUrl = \Joomla\CMS\Uri\Uri::root() . ltrim($rawPath, '/');
 
		$imageDesc  = htmlspecialchars($this->_field->attribs['imgdesc']  ?? '');
		$imageTitle = htmlspecialchars($this->_field->attribs['imgtitle'] ?? '');
		$maxW       = (int) ($this->_field->attribs['maxwidthlisting']  ?? 120);
		$maxH       = (int) ($this->_field->attribs['maxheightlisting'] ?? 90);
 
		// ID unique par colonne (side) + champ pour éviter la collision des deux modales
		$modalId = 'compare-img-' . htmlspecialchars($side) . '-' . (int) $this->_field->id;
 
		$changed = ($otherValue !== null && (string)$value !== (string)$otherValue);
 
		// Vignette cliquable
		$html  = '<div class="compare-img-wrapper" style="position:relative;display:inline-block;">';
		$html .= '<img src="' . htmlspecialchars($imageUrl) . '"'
		       . ' alt="' . $imageDesc . '" title="' . $imageTitle . '"'
		       . ' style="max-width:' . $maxW . 'px;max-height:' . $maxH . 'px;'
		       . 'object-fit:contain;cursor:pointer;border:1px solid #dee2e6;border-radius:4px;"'
		       . ' data-bs-toggle="modal" data-bs-target="#' . $modalId . '"'
		       . ' />';
		if ($changed) {
			$html .= '<span style="position:absolute;top:4px;right:4px;font-size:.65rem;'
			       . 'background:#fd7e14;color:#fff;border-radius:3px;padding:1px 5px;font-weight:600;">'
			       . \Joomla\CMS\Language\Text::_('COM_COLLECTOR_ITEM_HISTORY_COMPARE_CHANGED')
			       . '</span>';
		}
		$html .= '</div>';
 
		// Image agrandie
		$path   = JPATH_SITE . '/' . ltrim(HTMLHelper::cleanImageURL($rawPath)->url, '/');
		$taille = is_file($path) ? getimagesize($path) : false;
		$html  .= $this->renderModal($modalId, htmlspecialchars($imageUrl), $taille ? $taille[0] : 800, $taille ? $taille[1] : 600, $imageDesc, $imageTitle);
 
		return $html;
	}
	
	/**
	 * Method to display value in fulltitle
	 *
	 * Can be overloaded/supplemented by the child class
	 *
	 * @param	string		$value	Field value
	 */
	function getImportedValue($value, array $mapping = [])
	{	
		return $value;
	}
	
	/**
	 * Recherche dans le nom du fichier seulement : les noms de dossiers (« images/collector/collections/2 »)
	 * sont communs à beaucoup d'objets et répondraient à des mots courants.
	 */
	function getSearchWhereClause(&$query, $search_all_value)
	{
		$db     = Factory::getContainer()->get(DatabaseInterface::class);
		$text   = $db->quote('%' . $db->escape($search_all_value, true) . '%', false);
		$column = 'h.' . $this->_field->tablecolumn;

		return 'LOWER(SUBSTRING_INDEX(SUBSTRING_INDEX(' . $column . ", '#', 1), '/', -1)) LIKE LOWER(" . $text . ')';
	}

	public function normalizeForComparison(string $value): string
	{
		// "||||||" (uniquement des pipes) est équivalent à vide
		$stripped = str_replace('|', '', $value);
		return $stripped === '' ? '' : $value;
	}
}

