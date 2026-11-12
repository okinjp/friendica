<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Module\Api\Pleroma\Statuses;

use Friendica\Content\Smilies;
use Friendica\Database\DBA;
use Friendica\DI;
use Friendica\Model\Item;
use Friendica\Model\Post;
use Friendica\Module\BaseApi;

/**
 * Adds or removes an emoji reaction to a status, Pleroma/Akkoma style.
 *
 * PUT    /api/v1/pleroma/statuses/{id}/reactions/{emoji}
 * DELETE /api/v1/pleroma/statuses/{id}/reactions/{emoji}
 *
 * @see https://docs.pleroma.social/backend/development/API/pleroma_api/#emoji-reactions
 */
class Reaction extends BaseApi
{
	protected function put(array $request = [])
	{
		$this->react('emojireact');
	}

	protected function delete(array $request = [])
	{
		$this->react('unemojireact');
	}

	private function react(string $verb)
	{
		$this->checkAllowedScope(self::SCOPE_WRITE);
		$uid = self::getCurrentUserID();

		if (empty($this->parameters['id']) || empty($this->parameters['emoji'])) {
			$this->logAndJsonError(422, $this->errorFactory->UnprocessableEntity());
		}

		$emoji = rawurldecode($this->parameters['emoji']);

		// Only single Unicode emojis are supported for now. Custom emojis
		// (":name:" or a plain shortcode) need reaction bodies longer than
		// one character to be stored by the core first.
		if ((mb_strlen($emoji) != 1) || !Smilies::isEmojiPost($emoji)) {
			$this->logAndJsonError(422, $this->errorFactory->UnprocessableEntity());
		}

		$item = Post::selectOriginalForUser($uid, ['id', 'uri-id'], ['uri-id' => $this->parameters['id'], 'uid' => [$uid, 0]]);
		if (!DBA::isResult($item)) {
			$this->logAndJsonError(404, $this->errorFactory->RecordNotFound());
		}

		Item::performActivity($item['id'], $verb, $uid, null, null, null, null, $emoji);

		// @TODO Remove once mstdnStatus()->createFromUriId is fixed, see Favourite
		$isReblog = $item['uri-id'] != $this->parameters['id'];

		$this->earlyJsonExit(DI::mstdnStatus()->createFromUriId($this->parameters['id'], $uid, $isReblog)->toArray());
	}
}
