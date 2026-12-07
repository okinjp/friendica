<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Module\Api\Mastodon\Notifications;

use Friendica\DI;
use Friendica\Module\Api\Mastodon\Notifications as NotificationsModule;
use Friendica\Module\BaseApi;
use Friendica\Object\Api\Mastodon\Notification;

/**
 * @see https://docs.joinmastodon.org/methods/notifications/#unread-count
 */
class UnreadCount extends BaseApi
{
	protected function rawContent(array $request = [])
	{
		$this->checkAllowedScope(self::SCOPE_READ);
		$uid = self::getCurrentUserID();

		$request = $this->getRequest([
			'limit'         => 100, // Maximum number of results to return. Defaults to 100 notifications.
			'types'         => [],  // Array of types to include (follow, favourite, reblog, mention, poll, follow_request)
			'exclude_types' => [],  // Array of types to exclude (follow, favourite, reblog, mention, poll, follow_request)
			'account_id'    => 0,   // Return only notifications received from this account
		], $request);

		$excludeTypes = $request['exclude_types'];
		if (!empty($request['types'])) {
			// The shared condition builder filters by exclusion, so including
			// specific types is expressed by excluding every other known type.
			$knownTypes = [
				Notification::TYPE_INTRODUCTION,
				Notification::TYPE_FOLLOW,
				Notification::TYPE_LIKE,
				Notification::TYPE_RESHARE,
				Notification::TYPE_MENTION,
				Notification::TYPE_POST,
				Notification::TYPE_EMOJI_REACTION,
			];
			$excludeTypes = array_merge($excludeTypes, array_diff($knownTypes, $request['types']));
		}

		$condition = NotificationsModule::buildCondition($uid, [
			'include_all'   => false,
			'account_id'    => $request['account_id'],
			'exclude_types' => $excludeTypes,
		]);

		$count = DI::notification()->countForUser($uid, $condition);

		$this->earlyJsonExit(['count' => min($count, max(0, (int) $request['limit']))]);
	}
}
