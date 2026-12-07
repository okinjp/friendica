<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Module\Api\Mastodon\Accounts;

use Friendica\Database\DBA;
use Friendica\DI;
use Friendica\Model\Contact;
use Friendica\Module\BaseApi;

/**
 * @see https://docs.joinmastodon.org/methods/accounts/#familiar_followers
 */
class FamiliarFollowers extends BaseApi
{
	/**
	 * @throws \Friendica\Network\HTTPException\InternalServerErrorException
	 */
	protected function rawContent(array $request = [])
	{
		$this->checkAllowedScope(self::SCOPE_READ);
		$uid = self::getCurrentUserID();

		$request = $this->getRequest(['id' => []], $request);

		$ids = [];
		foreach ((array) $request['id'] as $id) {
			if (is_numeric($id) && (int) $id > 0 && !in_array((int) $id, $ids)) {
				$ids[] = (int) $id;
			}
		}
		$ids = array_slice($ids, 0, 40);

		$familiar = array_fill_keys($ids, []);

		if (!empty($ids)) {
			// Local accounts are recognised by their self contact, their
			// followers are part of their own contact list. The followers
			// of remote accounts are known through the contact relations.
			$localUids = [];
			$selfs = DBA::select('account-user-view', ['pid', 'uid'], ['pid' => $ids, 'self' => true]);
			while ($self = DBA::fetch($selfs)) {
				$localUids[$self['pid']] = $self['uid'];
			}
			DBA::close($selfs);

			$remoteIds = array_diff($ids, array_keys($localUids));

			// Both paths intersect the target's followers with the accounts
			// the current user follows.
			if (!empty($remoteIds)) {
				$condition = ["`cid` IN (" . substr(str_repeat("?, ", count($remoteIds)), 0, -2) . ") AND `follows` AND EXISTS(SELECT `pid` FROM `account-user-view` WHERE `account-user-view`.`uid` = ? AND `account-user-view`.`pid` = `contact-relation`.`relation-cid` AND `account-user-view`.`rel` IN (?, ?) AND NOT `account-user-view`.`self`)",
					...$remoteIds, $uid, Contact::SHARING, Contact::FRIEND];

				$relations = DBA::select('contact-relation', ['cid', 'relation-cid'], $condition);
				while ($relation = DBA::fetch($relations)) {
					if (count($familiar[$relation['cid']]) < 40) {
						$familiar[$relation['cid']][] = $relation['relation-cid'];
					}
				}
				DBA::close($relations);
			}

			if (!empty($localUids)) {
				$uidToPid = array_flip($localUids);
				$targetUids = array_values($localUids);

				$condition = ["`uid` IN (" . substr(str_repeat("?, ", count($targetUids)), 0, -2) . ") AND `rel` IN (?, ?) AND NOT `self` AND EXISTS(SELECT `pid` FROM `account-user-view` AS `mine` WHERE `mine`.`uid` = ? AND `mine`.`pid` = `account-user-view`.`pid` AND `mine`.`rel` IN (?, ?) AND NOT `mine`.`self`)",
					...$targetUids, Contact::FOLLOWER, Contact::FRIEND, $uid, Contact::SHARING, Contact::FRIEND];

				$followers = DBA::select('account-user-view', ['uid', 'pid'], $condition);
				while ($follower = DBA::fetch($followers)) {
					$targetPid = $uidToPid[$follower['uid']];
					if (count($familiar[$targetPid]) < 40) {
						$familiar[$targetPid][] = $follower['pid'];
					}
				}
				DBA::close($followers);
			}
		}

		$result = [];
		foreach ($ids as $id) {
			$accounts = [];
			foreach ($familiar[$id] as $contactId) {
				$accounts[] = DI::mstdnAccount()->createFromContactId($contactId, $uid);
			}
			$result[] = ['id' => (string) $id, 'accounts' => $accounts];
		}

		$this->earlyJsonExit($result);
	}
}
