<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Module\Api\Mastodon\Statuses;

use Friendica\Content\Smilies;
use Friendica\Database\DBA;
use Friendica\DI;
use Friendica\Model\Item;
use Friendica\Model\Post\EmojiReaction;
use Friendica\Model\Post;
use Friendica\Module\BaseApi;

/**
 * Removes every emoji reaction of the current user from a status,
 * Fedibird style.
 *
 * POST /api/v1/statuses/{id}/emoji_unreaction
 */
class EmojiUnreaction extends BaseApi
{
	protected function post(array $request = [])
	{
		$this->checkAllowedScope(self::SCOPE_WRITE);
		$uid = self::getCurrentUserID();

		if (empty($this->parameters['id'])) {
			$this->logAndJsonError(422, $this->errorFactory->UnprocessableEntity());
		}

		$item = Post::selectOriginalForUser($uid, ['id', 'uri-id'], ['uri-id' => $this->parameters['id'], 'uid' => [$uid, 0]]);
		if (!DBA::isResult($item)) {
			$this->logAndJsonError(404, $this->errorFactory->RecordNotFound());
		}

		$rows = DBA::select('post-user-view', ['body'], [
			'thr-parent-id' => $this->parameters['id'],
			'uid'           => $uid,
			'origin'        => true,
			'gravity'       => Item::GRAVITY_ACTIVITY,
			'deleted'       => false,
		]);

		$bodies = [];
		foreach (DBA::toArray($rows) as $row) {
			$body = (string) ($row['body'] ?? '');
			if ($body === '') {
				continue;
			}
			if (EmojiReaction::isBody($body) || ((mb_strlen($body) == 1) && Smilies::isEmojiPost($body))) {
				$bodies[$body] = true;
			}
		}

		foreach (array_keys($bodies) as $body) {
			Item::performActivity($item['id'], 'unemojireact', $uid, null, null, null, null, $body);
		}

		// @TODO Remove once mstdnStatus()->createFromUriId is fixed, see Favourite
		$isReblog = $item['uri-id'] != $this->parameters['id'];

		$this->earlyJsonExit(DI::mstdnStatus()->createFromUriId($this->parameters['id'], $uid, $isReblog)->toArray());
	}
}
