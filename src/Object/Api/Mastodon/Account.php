<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Object\Api\Mastodon;

use Friendica\App\BaseURL;
use Friendica\BaseDataTransferObject;
use Friendica\Collection\Api\Mastodon\Fields;
use Friendica\Content\Text\BBCode;
use Friendica\Core\Cache\Enum\Duration;
use Friendica\Database\DBA;
use Friendica\DI;
use Friendica\Model\Contact;
use Friendica\Network\HTTPClient\Client\HttpClientAccept;
use Friendica\Network\HTTPClient\Client\HttpClientOptions;
use Friendica\Util\DateTimeFormat;
use Friendica\Util\CustomEmojiRegistry;
use Friendica\Util\Images;
use Friendica\Util\Proxy;

/**
 * Class Account
 *
 * @see https://docs.joinmastodon.org/entities/account
 */
class Account extends BaseDataTransferObject
{
	/** @var string */
	protected $id;
	/** @var string */
	protected $username;
	/** @var string */
	protected $acct;
	/** @var string */
	protected $display_name;
	/** @var bool */
	protected $locked;
	/** @var bool|null */
	protected $bot = null;
	/** @var bool */
	protected $discoverable;
	/** @var bool */
	protected $indexable;
	/** @var bool */
	protected $group;
	/** @var string|null (Datetime) */
	protected $created_at;
	/** @var string */
	protected $note;
	/** @var string (URL)*/
	protected $url;
	/** @var string (URL)*/
	protected $uri;
	/** @var string (URL) */
	protected $avatar;
	/** @var string (URL) */
	protected $avatar_static;
	/** @var string (URL) */
	protected $header;
	/** @var string (URL) */
	protected $header_static;
	/** @var int */
	protected $followers_count;
	/** @var int */
	protected $following_count;
	/** @var int */
	protected $statuses_count;
	/** @var string|null (Datetime) */
	protected $last_status_at = null;
	/** @var bool|null */
	protected $hide_collections;
	/** @var Emoji[] */
	protected $emojis;
	/** @var Account|null */
	protected $moved = null;
	/** @var Field[]|null */
	protected $fields = null;
	/** @var Source|null */
	protected $source = null;
	/** @var string|null kmyblue extension: software of the account's home server */
	protected $software = null;
	/** @var array|null kmyblue extension: feature flags of the account's home server */
	protected $server_features = null;
	/** @var array|null kmyblue extension: account settings, incl. the emoji reaction policy */
	protected $other_settings = null;

	/**
	 * Creates an account record from a public contact record. Expects all contact table fields to be set.
	 *
	 * @param BaseURL $baseUrl
	 * @param array   $account entry of "account-user-view"
	 * @param Fields  $fields  Profile fields
	 * @throws \Friendica\Network\HTTPException\InternalServerErrorException
	 */
	public function __construct(BaseURL $baseUrl, array $account, Fields $fields, ?Source $source)
	{
		$this->id       = (string) $account['pid'];
		$this->username = $account['nick'];
		$this->acct     = str_starts_with((string) $account['url'], $baseUrl . '/')
				? $account['nick']
				: $account['addr'];
		$this->display_name = $account['name'];
		$this->locked       = (bool) $account['manually-approve'];
		$this->bot          = ($account['contact-type'] == Contact::TYPE_NEWS);
		$this->discoverable = !$account['unsearchable'];
		$this->indexable    = $this->discoverable;
		$this->group        = ($account['contact-type'] == Contact::TYPE_COMMUNITY);

		$this->created_at = DateTimeFormat::utc($account['created'] ?: DBA::NULL_DATETIME, DateTimeFormat::JSON);

		$this->note            = BBCode::convertForUriId($account['uri-id'], $account['about'], BBCode::EXTERNAL);
		$this->url             = Contact::getProfileLink($account);
		$this->uri             = $account['url'];
		$this->avatar          = Contact::getAvatarUrlForId($account['id'] ?? 0 ?: $account['pid'], Proxy::SIZE_SMALL, $account['updated'], $account['guid'] ?? '');
		$this->avatar_static   = Contact::getAvatarUrlForId($account['id'] ?? 0 ?: $account['pid'], Proxy::SIZE_SMALL, $account['updated'], $account['guid'] ?? '', true);
		$this->header          = Contact::getHeaderUrlForId($account['id'] ?? 0 ?: $account['pid'], '', $account['updated'], $account['guid'] ?? '');
		$this->header_static   = Contact::getHeaderUrlForId($account['id'] ?? 0 ?: $account['pid'], '', $account['updated'], $account['guid'] ?? '', true);
		$this->followers_count = $account['ap-followers_count'] ?? $account['diaspora-interacted_count'] ?? 0;
		$this->following_count = $account['ap-following_count'] ?? $account['diaspora-interacting_count'] ?? 0;
		$this->statuses_count  = $account['ap-statuses_count']  ?? $account['diaspora-post_count'] ?? 0;

		$lastItem             = $account['last-item'] ? DateTimeFormat::utc($account['last-item'], 'Y-m-d') : DBA::NULL_DATETIME;
		$this->last_status_at = $lastItem != DBA::NULL_DATETIME ? DateTimeFormat::utc($lastItem, DateTimeFormat::JSON) : null;

		// Stock Friendica hardcodes no custom emojis per account.
		// ien custom patch (core v2.10): resolve the custom emojis
		// used in the display name so API clients that render names
		// from account.emojis (ZonePane, kmyblue family, ...) can
		// show them as images. See nameEmojis() below.
		$this->emojis = self::nameEmojis($baseUrl, $account);
		$this->fields = $fields->getArrayCopy();
		$this->source = $source;

		// kmyblue extensions (ien patch, core v2.13): clients on the
		// Fedibird / kmyblue branch (ZonePane and others) gate the
		// per-post reaction UI on the *author's* home server, read
		// from account.server_features, and the viewer's permission
		// from account.other_settings.emoji_reaction_policy. Stock
		// Friendica serves neither, so such clients treated every
		// post here as "emoji reactions not supported" even though
		// the instance itself advertises the capability.
		$this->software        = self::homeSoftware($baseUrl, $account);
		$this->server_features = self::serverFeatures($baseUrl, $account, (string) $this->software);
		// This server has no per-account reaction policy; reacting
		// is allowed for every signed-in user, local or remote.
		$this->other_settings = ['emoji_reaction_policy' => 'allow'];
	}

	/**
	 * ien patch (core v2.13): the software name of the account's
	 * home server ('friendica' for local accounts, otherwise the
	 * platform Friendica's server discovery recorded for it).
	 */
	private static function homeSoftware(BaseURL $baseUrl, array $account): string
	{
		if (str_starts_with((string) ($account['url'] ?? ''), $baseUrl . '/')) {
			return 'friendica';
		}

		static $platforms = [];
		$gsid = (int) ($account['gsid'] ?? 0);
		if ($gsid > 0) {
			if (!array_key_exists($gsid, $platforms)) {
				$gserver            = DBA::selectFirst('gserver', ['platform'], ['id' => $gsid]);
				$platforms[$gsid]   = DBA::isResult($gserver) ? strtolower((string) $gserver['platform']) : '';
			}
			return $platforms[$gsid];
		}

		return '';
	}

	/**
	 * ien patch (core v2.13): the kmyblue-shaped feature flags of
	 * the account's home server. The judgement mirrors what kmyblue
	 * itself embeds for remote accounts: software with established
	 * native emoji reaction support counts as capable; anything
	 * else counts only when the server explicitly declares the
	 * Fedibird capability in its nodeinfo metadata.features.
	 */
	private static function serverFeatures(BaseURL $baseUrl, array $account, string $software): array
	{
		$features = ['emoji_reaction' => false, 'status_reference' => false, 'circle' => false, 'legacy_quote' => false];

		if (str_starts_with((string) ($account['url'] ?? ''), $baseUrl . '/')) {
			$features['emoji_reaction'] = true;
			return $features;
		}

		switch ($software) {
			case 'misskey':
			case 'meisskey':
			case 'cherrypick':
			case 'sharkey':
			case 'firefish':
			case 'iceshrimp':
			case 'cheripia':
			case 'groundpolis':
				$features['emoji_reaction'] = true;
				$features['legacy_quote']   = true;
				return $features;
			case 'fedibird':
			case 'kmyblue':
				return ['emoji_reaction' => true, 'status_reference' => true, 'circle' => true, 'legacy_quote' => true];
			case 'pleroma':
			case 'akkoma':
				$features['emoji_reaction'] = true;
				return $features;
		}

		$host = (string) parse_url((string) ($account['url'] ?? ''), PHP_URL_HOST);
		if ($host === '' && str_contains((string) ($account['addr'] ?? ''), '@')) {
			$host = (string) substr(strrchr((string) $account['addr'], '@'), 1);
		}
		if ($host !== '') {
			$features['emoji_reaction'] = self::homeDeclaresEmojiReaction($host);
		}
		return $features;
	}

	/**
	 * ien patch (core v2.13): whether a remote host declares
	 * 'emoji_reaction' in its nodeinfo metadata.features (the
	 * server-to-server capability declaration of core v2.5).
	 * Cached per host for a day; failures count as "not declared".
	 */
	private static function homeDeclaresEmojiReaction(string $host): bool
	{
		if (!preg_match('/^[A-Za-z0-9.-]+$/', $host)) {
			return false;
		}

		$key    = 'tenpu_account_features:' . $host;
		$cached = DI::cache()->get($key);
		if (is_bool($cached)) {
			return $cached;
		}

		$found = false;
		try {
			$response = DI::httpClient()->get('https://' . $host . '/.well-known/nodeinfo', HttpClientAccept::JSON, [HttpClientOptions::TIMEOUT => 10]);
			$data     = json_decode($response->getBodyString(), true);
			$href     = '';
			foreach (($data['links'] ?? []) as $link) {
				if (isset($link['rel'], $link['href']) && str_contains((string) $link['rel'], 'nodeinfo.diaspora.software/ns/schema/2.')) {
					$href = (string) $link['href'];
					break;
				}
			}
			if ($href !== '' && str_starts_with($href, 'https://')) {
				$response = DI::httpClient()->get($href, HttpClientAccept::JSON, [HttpClientOptions::TIMEOUT => 10]);
				$data     = json_decode($response->getBodyString(), true);
				$declared = $data['metadata']['features'] ?? [];
				$found    = is_array($declared) && in_array('emoji_reaction', $declared, true);
			}
		} catch (\Throwable $e) {
			$found = false;
		}

		DI::cache()->set($key, $found, Duration::DAY);
		return $found;
	}

	/**
	 * Returns the current entity as an array
	 *
	 * @return array
	 */
	public function toArray(): array
	{
		$account = parent::toArray();

		if (empty($account['moved'])) {
			unset($account['moved']);
		}

		if (empty($account['source'])) {
			unset($account['source']);
		}

		return $account;
	}

	/**
	 * ien custom patch (core v2.10): the custom emojis used in this
	 * account's display name, as Mastodon Emoji entities.
	 *
	 * Stock Friendica stores display names as raw text and discards
	 * the Emoji tags on remote actors, so the icon URLs are resolved
	 * on demand: local accounts from the custom_emojis addon registry
	 * (when installed), remote accounts from the emoji list their
	 * home instance publishes (Misskey family: POST /api/emojis;
	 * Mastodon family: GET /api/v1/custom_emojis), cached per host
	 * for an hour under the same key the addon uses. Names without
	 * shortcodes — the vast majority — return immediately, and
	 * anything unresolvable is simply omitted, leaving the name as
	 * plain text exactly as stock Friendica serves it.
	 *
	 * @return Emoji[]
	 */
	private static function nameEmojis(BaseURL $baseUrl, array $account): array
	{
		$name = (string) ($account['name'] ?? '');
		if (!preg_match_all('/:([^:\s]{1,80}):/u', $name, $matches)) {
			return [];
		}
		$codes = array_values(array_unique($matches[1]));

		$map = [];
		if (str_starts_with((string) ($account['url'] ?? ''), $baseUrl . '/')) {
			$map = self::localNameEmojiMap($baseUrl);
		} else {
			$host = (string) parse_url((string) ($account['url'] ?? ''), PHP_URL_HOST);
			if ($host === '' && str_contains((string) ($account['addr'] ?? ''), '@')) {
				$host = (string) substr(strrchr((string) $account['addr'], '@'), 1);
			}
			if ($host !== '') {
				$map = self::homeNameEmojiMap($host);
			}
		}

		$emojis = [];
		foreach ($codes as $code) {
			$url = $map[$code] ?? $map[str_replace('_', '', $code)] ?? null;
			if ($url !== null) {
				$emojis[] = new Emoji($code, $url);
			}
		}
		return $emojis;
	}

	/** shortcode => icon URL from this server's custom emoji registry. */
	private static function localNameEmojiMap(BaseURL $baseUrl): array
	{
		$key    = 'custom_emoji_registry:local';
		$cached = DI::cache()->get($key);
		if (is_array($cached)) {
			return $cached;
		}

		$map = [];
		foreach (CustomEmojiRegistry::photoRids() as $shortcode => $rid) {
			$photo = DBA::selectFirst('photo', ['type'], ['resource-id' => $rid, 'scale' => 0]);
			$ext   = DBA::isResult($photo) ? Images::getExtensionByMimeType($photo['type']) : '';
			$map[$shortcode] = $baseUrl . '/photo/' . $rid . '-0' . $ext;
		}

		DI::cache()->set($key, $map, Duration::HOUR);
		return $map;
	}

	/** name => icon URL map published by a remote host (cached 1 hour). */
	private static function homeNameEmojiMap(string $host): array
	{
		if (!preg_match('/^[A-Za-z0-9.-]+$/', $host)) {
			return [];
		}
		// Same cache key/format as the custom_emojis addon,
		// so web and API resolution share one fetch per host.
		$key    = CustomEmojiRegistry::homeEmojisCacheKey($host);
		$cached = DI::cache()->get($key);
		if (is_array($cached)) {
			return $cached;
		}

		$map = [];
		try {
			$response = DI::httpClient()->post('https://' . $host . '/api/emojis', '{}', ['Content-Type' => 'application/json'], 10);
			$data     = json_decode($response->getBodyString(), true);
			if (isset($data['emojis']) && is_array($data['emojis'])) {
				foreach ($data['emojis'] as $entry) {
					if (is_array($entry) && !empty($entry['name']) && !empty($entry['url'])) {
						$map[(string) $entry['name']] = (string) $entry['url'];
					}
				}
			}
		} catch (\Throwable) {
			$map = [];
		}

		if (empty($map)) {
			try {
				$response = DI::httpClient()->get('https://' . $host . '/api/v1/custom_emojis', HttpClientAccept::JSON, [HttpClientOptions::TIMEOUT => 10]);
				$data     = json_decode($response->getBodyString(), true);
				if (is_array($data)) {
					foreach ($data as $entry) {
						if (is_array($entry) && !empty($entry['shortcode'])) {
							$url = (string) ($entry['url'] ?? $entry['static_url'] ?? '');
							if ($url !== '') {
								$map[(string) $entry['shortcode']] = $url;
							}
						}
					}
				}
			} catch (\Throwable) {
				$map = [];
			}
		}

		foreach ($map as $name => $url) {
			if (!str_starts_with($url, 'https://') || preg_match('/[\s"\'<>]/', $url)) {
				unset($map[$name]);
			}
		}

		DI::cache()->set($key, $map, Duration::HOUR);
		return $map;
	}
}
