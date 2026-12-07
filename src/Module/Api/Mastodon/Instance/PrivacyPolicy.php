<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Module\Api\Mastodon\Instance;

use DateTime;
use Friendica\App\Arguments;
use Friendica\App\BaseURL;
use Friendica\AppHelper;
use Friendica\Core\Config\Capability\IManageConfigValues;
use Friendica\Core\L10n;
use Friendica\Model\User;
use Friendica\Module\Api\ApiResponse;
use Friendica\Module\BaseApi;
use Friendica\Network\HTTPException;
use Friendica\Object\Api\Mastodon;
use Friendica\Util\Profiler;
use Psr\Log\LoggerInterface;

/**
 * @see https://docs.joinmastodon.org/methods/instance/#privacy_policy
 */
class PrivacyPolicy extends BaseApi
{
	public function __construct(\Friendica\Factory\Api\Mastodon\Error $errorFactory, AppHelper $appHelper, L10n $l10n, BaseURL $baseUrl, Arguments $args, LoggerInterface $logger, Profiler $profiler, ApiResponse $response, private readonly IManageConfigValues $config, array $server, array $parameters = [])
	{
		parent::__construct($errorFactory, $appHelper, $l10n, $baseUrl, $args, $logger, $profiler, $response, $server, $parameters);
	}

	/**
	 * @throws HTTPException\InternalServerErrorException
	 */
	protected function rawContent(array $request = []): never
	{
		$content = '';

		// The privacy statement is part of the terms of service page, see Module\Tos
		if ($this->config->get('system', 'tosprivstatement')) {
			$paragraphs = [
				$this->t('At the time of registration, and for providing communications between the user account and their contacts, the user has to provide a display name, a username and a working email address. The names will be accessible on the profile page of the account by any visitor of the page, even if other profile details are not displayed. The email address will only be used to send the user notifications about interactions, but wont be visibly displayed. The listing of an account in the node\'s user directory or the global user directory is optional and can be controlled in the user settings, it is not necessary for communication.'),
				$this->t('This data is required for communication and is passed on to the nodes of the communication partners and is stored there. Users can enter additional private data that may be transmitted to the communication partners accounts.'),
				$this->t('At any point in time a logged in user can export their account data from the <a href="%1$s">account settings</a>. If the user wants to delete their account they can do so at <a href="%2$s">%2$s</a>. The deletion of the account will be permanent. Deletion of the data will also be requested from the nodes of the communication partners.', $this->baseUrl . '/settings/userexport', $this->baseUrl . '/settings/removeme'),
			];

			$content = '<p>' . implode('</p><p>', $paragraphs) . '</p>';
		}

		$account = User::getSystemAccount();

		// The system account update time is not always set, fall back to its
		// creation time so that updated_at stays a stable, meaningful date.
		$updated = new DateTime($account['updated'] ?? 'now');
		if ($updated->format('Y') < 2000) {
			$updated = new DateTime($account['created'] ?? 'now');
		}
		if ($updated->format('Y') < 2000) {
			$updated = new DateTime('@0');
		}

		$this->earlyJsonExit(new Mastodon\PrivacyPolicy($updated, $content));
	}
}
