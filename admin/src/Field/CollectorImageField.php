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

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Form\Field\MediaField;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Uri\Uri;
use Steevo\Component\Collector\Administrator\Classes\Field\Image\ImageUpload;

defined('_JEXEC') or die;

/**
 * Form Field class for the Collector.
 *
 * @package		Collector
 */
class CollectorImageField extends MediaField
{
	protected $type = 'CollectorImage';
	
	/**
     * The directory.
     *
     * @var    string
     * @since  3.2
     */
    protected $directory = 'collector';

    /**
     * Layout to render
     *
     * @var    string
     * @since  3.5
     */
    //protected $layout = 'joomla.form.field.collectormedia';

    protected static $initialised = false;
	
	/**
	 * Champ Média de Joomla ; sur le site, envoi direct d'une image pour un membre sans accès aux médias
	 * (le gestionnaire de médias lui répondrait par une erreur 403).
	 */
	protected function getInput()
	{
		if (!$this->isUpload()) {
			return parent::getInput();
		}

		$document = Factory::getApplication()->getDocument();
		$document->getWebAssetManager()->registerAndUseScript(
			'com_collector.field-image',
			'com_collector/field-image.js',
			['version' => 'auto'],
			['defer' => true],
			['core']
		);

		$esc   = static fn ($text) => htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
		$path  = HTMLHelper::cleanImageURL(explode('|', (string) $this->value)[0])->url;
		$url   = $path !== '' && is_file(JPATH_ROOT . '/' . $path) ? Uri::root(true) . '/' . $path : '';
		$max   = ImageUpload::maxBytes();
		$texts = [
			'choose'  => Text::_('COM_COLLECTOR_IMAGE_UPLOAD_CHOOSE'),
			'change'  => Text::_('COM_COLLECTOR_IMAGE_UPLOAD_CHANGE'),
			'sending' => Text::_('COM_COLLECTOR_IMAGE_UPLOAD_SENDING'),
			'done'    => Text::_('COM_COLLECTOR_IMAGE_UPLOAD_DONE'),
			'removed' => Text::_('COM_COLLECTOR_IMAGE_UPLOAD_REMOVED'),
			'wait'    => Text::_('COM_COLLECTOR_IMAGE_UPLOAD_WAIT'),
			'error'   => Text::_('COM_COLLECTOR_IMAGE_UPLOAD_ERROR'),
			'format'  => Text::_('COM_COLLECTOR_IMAGE_UPLOAD_FORMAT'),
			'tooBig'  => Text::sprintf('COM_COLLECTOR_IMAGE_UPLOAD_TOO_BIG', ImageUpload::megabytes($max)),
		];

		return '<div class="collector-image-upload" data-field="' . (int) $this->element['fieldid'] . '" data-item="' . (int) $this->form->getValue('id') . '"'
			. ' data-url="' . $esc(Uri::root(true) . '/index.php?option=com_collector&task=field.request&format=json') . '"'
			. ' data-token="' . Session::getFormToken() . '" data-max="' . $max . '"'
			. ' data-texts="' . $esc(json_encode($texts)) . '">'
			. '<input type="text" class="visually-hidden' . ($this->required ? ' required' : '') . '" tabindex="-1" readonly'
			. ' name="' . $this->name . '" id="' . $this->id . '" value="' . $esc($this->value) . '"' . ($this->required ? ' required' : '') . '>'
			. '<input type="file" hidden data-role="file" accept="' . ImageUpload::ACCEPT . '">'
			. '<img data-role="preview" alt="" src="' . $esc($url) . '"' . ($url === '' ? ' hidden' : '')
			. ' style="max-width:min(100%,240px);max-height:180px;margin-bottom:.5rem;">'
			. '<div class="d-flex flex-wrap gap-2">'
			. '<button type="button" class="btn btn-primary" data-role="choose" aria-describedby="' . $this->id . '-hint">'
			. '<span class="icon-upload" aria-hidden="true"></span> <span data-role="label">' . $texts[$path === '' ? 'choose' : 'change'] . '</span></button>'
			. '<button type="button" class="btn btn-secondary" data-role="remove"' . ($path === '' ? ' hidden' : '') . '>'
			. '<span class="icon-times" aria-hidden="true"></span> ' . Text::_('COM_COLLECTOR_IMAGE_UPLOAD_REMOVE') . '</button>'
			. '</div>'
			. '<div class="small mt-1" id="' . $this->id . '-hint">' . Text::sprintf('COM_COLLECTOR_IMAGE_UPLOAD_HINT', ImageUpload::megabytes($max)) . '</div>'
			. '<div class="mt-1" data-role="status" role="status"></div>'
			. '</div>';
	}

	/**
	 * Envoi direct : formulaire d'un objet sur le site, pour qui n'a pas accès au gestionnaire de médias
	 * (mêmes droits que ceux vérifiés par Joomla à l'ouverture de celui-ci)
	 */
	private function isUpload(): bool
	{
		$app  = Factory::getApplication();
		$user = $app->getIdentity();

		return $app->isClient('site')
			&& (int) $this->element['fieldid'] > 0
			&& !$this->readonly && !$this->disabled
			&& !$user->authorise('core.manage', 'com_media')
			&& !$user->authorise('core.create', 'com_media');
	}

	// Saisie : champ Média de Joomla (chemin de l'image seul). L'ancienne saisie de Joomla 3, qui ajoutait
	// titre, alt et tailles séparés par des barres, a été retirée ; ces valeurs sont converties à la mise à jour.
}