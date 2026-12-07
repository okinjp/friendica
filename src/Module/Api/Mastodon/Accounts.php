<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Module\Api\Mastodon;

use Friendica\App\Router;
use Friendica\Database\DBA;
use Friendica\DI;
use Friendica\Model\Contact;
use Friendica\Module\BaseApi;

/**
 * @see https://docs.joinmastodon.org/methods/accounts/
 */
class Accounts extends BaseApi
{
	/**
	 * @throws \Friendica\Network\HTTPException\InternalServerErrorException
	 */
	protected function rawContent(array $request = [])
	{
		$uid = self::getCurrentUserID();

		if (!empty($this->parameters['id']) || !empty($this->parameters['name'])) {
			if (!empty($this->parameters['id'])) {
				$id = $this->parameters['id'];
				if (!DBA::exists('contact', ['id' => $id, 'uid' => 0])) {
					$this->logAndJsonError(404, $this->errorFactory->RecordNotFound());
				}
			} else {
				$contact = Contact::selectFirst(['id'], ['nick' => $this->parameters['name'], 'uid' => 0]);
				if (!empty($contact['id'])) {
					$id = $contact['id'];
				} elseif (!($id = Contact::getIdForURL($this->parameters['name'], 0, false))) {
					$this->logAndJsonError(404, $this->errorFactory->RecordNotFound());
				}
			}

			$account = DI::mstdnAccount()->createFromContactId($id, $uid);
			$this->earlyJsonExit($account);
		}

		// Multiple accounts: GET /api/v1/accounts?id[]=1&id[]=2
		$request = $this->getRequest([
			'id' => [],
		], $request);

		if (!is_array($request['id'])) {
			$request['id'] = [$request['id']];
		}

		$ids = [];
		foreach ($request['id'] as $id) {
			$id = (int)$id;
			if ($id > 0 && !in_array($id, $ids)) {
				$ids[] = $id;
			}
		}

		// Mastodon accepts a maximum of 40 account ids
		$ids = array_slice($ids, 0, 40);

		$accounts = [];

		if (!empty($ids)) {
			$existing = [];
			$contacts = DBA::select('contact', ['id'], ['id' => $ids, 'uid' => 0]);
			while ($contact = DBA::fetch($contacts)) {
				$existing[] = (int)$contact['id'];
			}
			DBA::close($contacts);

			foreach ($ids as $id) {
				if (in_array($id, $existing)) {
					$accounts[] = DI::mstdnAccount()->createFromContactId($id, $uid);
				}
			}
		}

		$this->earlyJsonExit($accounts);
	}

	/**
	 * Account registration via the API is not supported
	 *
	 * @throws \Friendica\Network\HTTPException\InternalServerErrorException
	 */
	protected function post(array $request = [])
	{
		$this->response->unsupported(Router::POST, $request);
	}
}
