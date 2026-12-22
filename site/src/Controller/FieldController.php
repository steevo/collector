<?php
/**
 * @package     Collector
 * @copyright   Copyright (C) 2010 - 2026 Philippe Ousset. All rights reserved.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Steevo\Component\Collector\Site\Controller;

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Response\JsonResponse;
use Joomla\CMS\Session\Session;
use Joomla\Database\DatabaseInterface;
use Joomla\Registry\Registry;
use Steevo\Component\Collector\Administrator\Classes\CollectorField;
use Steevo\Component\Collector\Administrator\Helper\CollectorHelper;

/**
 * Actions d'un champ pendant la saisie d'un objet sur le site (envoi d'un fichier…).
 *
 * Ce contrôleur ne connaît aucun type de champ : il vérifie que l'utilisateur peut saisir l'objet, puis
 * laisse faire le type du champ (CollectorField::formRequest).
 *
 * Requête : task=field.request, field (id du champ), item (id de l'objet, 0 pour un nouveau), et les données du champ.
 */
class FieldController extends BaseController
{
	public function request(): void
	{
		try {
			if (!Session::checkToken()) {
				throw new \RuntimeException(Text::_('JINVALID_TOKEN_NOTICE'), 403);
			}

			$response = new JsonResponse($this->getField()->formRequest($this->input));
		} catch (\RuntimeException $e) {
			$this->app->setHeader('status', $e->getCode() === 403 ? 403 : 400, true);
			$response = new JsonResponse(null, $e->getMessage(), true);
		}

		$this->app->setHeader('Content-Type', 'application/json; charset=utf-8', true);
		$this->app->setHeader('Cache-Control', 'no-store', true);
		$this->app->sendHeaders();

		echo $response;

		$this->app->close();
	}

	/**
	 * Champ demandé, si l'utilisateur peut saisir l'objet : le modifier ou le créer, ou le proposer
	 */
	private function getField(): CollectorField
	{
		$db     = Factory::getContainer()->get(DatabaseInterface::class);
		$user   = $this->app->getIdentity();
		$itemId = $this->input->getInt('item', 0);

		$field = $db->setQuery(
			$db->getQuery(true)
				->select('f.*, t.type AS type')
				->from($db->quoteName('#__collector_fields', 'f'))
				->join('INNER', $db->quoteName('#__collector_fields_type', 't') . ' ON t.id = f.type')
				->where('f.id = ' . $this->input->getInt('field', 0))
		)->loadObject();

		$allowed = false;

		if ($field && !$user->guest) {
			$collection = (int) $field->collection;

			if ($itemId) {
				$item = $db->setQuery(
					'SELECT id, created_by FROM #__collector_items WHERE id = ' . $itemId . ' AND collection = ' . $collection
				)->loadObject();

				$allowed = $item && (CollectorHelper::canEditDirectly($collection, $itemId, (int) $item->created_by, $user)
					|| CollectorHelper::canPropose($collection, $itemId, $user));
			} else {
				$allowed = $user->authorise('core.create', 'com_collector.collection.' . $collection)
					|| CollectorHelper::canPropose($collection, 0, $user);
			}
		}

		if (!$allowed) {
			throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
		}

		$field->attribs = (new Registry((string) $field->attribs))->toArray();

		return CollectorField::getInstance($collection, $field, $itemId);
	}
}
