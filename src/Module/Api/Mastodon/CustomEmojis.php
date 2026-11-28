<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Module\Api\Mastodon;

use Friendica\Content\Smilies;
use Friendica\DI;
use Friendica\Module\BaseApi;
use Friendica\Network\HTTPException;

/**
 * @see https://docs.joinmastodon.org/methods/accounts/follow_requests
 */
class CustomEmojis extends BaseApi
{
	/**
	 * @throws HTTPException\InternalServerErrorException
	 * @throws \ImagickException
	 * @see https://docs.joinmastodon.org/methods/accounts/follow_requests#pending-follows
	 */
	protected function rawContent(array $request = []): never
	{
		$smilies = Smilies::getList();

		// ien patch (core v2.13): stock Friendica exports its
		// built-in text smilies here as well, but those are not
		// custom emojis. Most duplicate a plain Unicode emoji,
		// several share a single 16x16 image under alias codes
		// (o.O / O.o / o_O / O_o, beer / homebrew, red# /
		// red#matrix), two are link badges rather than emojis
		// (~friendica, red#), and the alias names ('.', '#', '~')
		// are not valid Mastodon shortcodes — clients render a
		// picker full of blurry entries that cannot even be
		// selected. Only serve real custom emojis: the ones
		// addons register (registry photos and addon icon files).
		// Built-in smilies keep working in post text through the
		// usual Smilies conversion; they are only dropped from
		// this API list. Core icons all live under /images/.
		$texts = [];
		$icons = [];
		foreach (($smilies['texts'] ?? []) as $i => $text) {
			$icon = (string) ($smilies['icons'][$i] ?? '');
			if (preg_match('/src="([^"]+)"/', $icon, $matches) && str_contains($matches[1], '/images/')) {
				continue;
			}
			$texts[] = $text;
			$icons[] = $icon;
		}

		$emojis = DI::mstdnEmoji()->createCollectionFromSmilies(['texts' => $texts, 'icons' => $icons]);

		$this->earlyJsonExit($emojis->getArrayCopy());
	}
}
