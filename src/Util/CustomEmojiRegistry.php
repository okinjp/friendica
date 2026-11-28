<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Util;

use Friendica\Database\DBA;
use Friendica\Database\DBStructure;
use Friendica\DI;

/**
 * The single access point from core code to the custom emoji
 * registry provided by the "custom_emojis" addon.
 *
 * The registry is optional: the addon may not be installed or may be
 * disabled, and core must degrade gracefully in both cases. Every
 * method here therefore treats an unavailable registry as an empty
 * one and never lets an error escape. Callers must not query the
 * registry table or reproduce its cache keys themselves, so that the
 * addon's storage details can change in exactly one place.
 */
class CustomEmojiRegistry
{
	public const ADDON_ID = 'custom_emojis';
	public const TABLE    = 'custom_emojis';

	/**
	 * Whether the registry can currently be read: the addon is
	 * enabled and its table exists.
	 */
	public static function isAvailable(): bool
	{
		try {
			return DI::addonHelper()->isAddonEnabled(self::ADDON_ID)
				&& DBStructure::existsTable(self::TABLE);
		} catch (\Throwable $e) {
			return false;
		}
	}

	/**
	 * All registered emojis as shortcode => Photo resource id.
	 * Empty when the registry is unavailable.
	 *
	 * @return array<string, string>
	 */
	public static function photoRids(): array
	{
		if (!self::isAvailable()) {
			return [];
		}

		$map = [];
		try {
			$rows = DBA::select(self::TABLE, ['shortcode', 'photo_rid'], []);
			foreach (DBA::toArray($rows) as $row) {
				$map[(string) $row['shortcode']] = (string) $row['photo_rid'];
			}
		} catch (\Throwable $e) {
			return [];
		}
		return $map;
	}

	/**
	 * The Photo resource id for one shortcode, or null when the
	 * emoji is not registered or the registry is unavailable.
	 */
	public static function photoRid(string $shortcode): ?string
	{
		if (!self::isAvailable()) {
			return null;
		}

		try {
			$row = DBA::selectFirst(self::TABLE, ['photo_rid'], ['shortcode' => $shortcode]);
			return DBA::isResult($row) ? (string) $row['photo_rid'] : null;
		} catch (\Throwable $e) {
			return null;
		}
	}

	/**
	 * Cache key for the emoji list published by a remote host. The
	 * custom_emojis addon uses the same key and format, so the web
	 * UI and the API share one fetch per host.
	 */
	public static function homeEmojisCacheKey(string $host): string
	{
		return 'custom_emojis:home_emojis:' . $host;
	}
}
