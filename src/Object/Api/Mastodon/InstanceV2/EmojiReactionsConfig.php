<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Object\Api\Mastodon\InstanceV2;

use Friendica\BaseDataTransferObject;

/**
 * Class EmojiReactionsConfig
 *
 * kmyblue extension of the instance configuration: the limits of
 * the emoji reaction feature, read by clients on the Fedibird /
 * kmyblue branch (ZonePane and others) to decide how many
 * reactions a user may add to one post.
 *
 * ien patch (core v2.13): this server places no limit on emoji
 * reactions (any number of distinct emojis per account and post),
 * so all three values carry 32767 — the same "effectively
 * unlimited" value kmyblue itself reports for max_reactions
 * (signed int16 maximum).
 *
 * @see https://github.com/kmycode/mastodon/wiki/絵文字リアクションAPI
 */
class EmojiReactionsConfig extends BaseDataTransferObject
{
	/** @var int */
	protected $max_reactions = 32767;
	/** @var int */
	protected $max_reactions_per_account = 32767;
	/** @var int */
	protected $max_reactions_per_remote_account = 32767;
}
