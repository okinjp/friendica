<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Module\Api\Mastodon\Instance;

use Friendica\App\Arguments;
use Friendica\App\BaseURL;
use Friendica\AppHelper;
use Friendica\Content\Text\BBCode;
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
 * @see https://docs.joinmastodon.org/methods/instance/#terms_of_service
 */
class TermsOfService extends BaseApi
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
		// Friendica does not keep dated versions of the terms of service
		if (!empty($this->parameters['date'])) {
			$this->logAndJsonError(404, $this->errorFactory->RecordNotFound());
		}

		$content = '';

		if ($this->config->get('system', 'tosdisplay')) {
			$content = BBCode::convertForUriId(User::getSystemUriId(), $this->config->get('system', 'tostext') ?? '');

			$lines = $this->config->get('system', 'tosrules', '');
			if (!empty($lines)) {
				$rules = '[ol]';
				foreach (explode("\n", $lines) as $line) {
					if (trim($line)) {
						$rules .= "\n[li]" . trim($line);
					}
				}
				$rules .= "\n[/ol]\n";
				$content .= BBCode::convertForUriId(User::getSystemUriId(), $rules);
			}
		}

		$this->earlyJsonExit(new Mastodon\TermsOfService(null, true, $content));
	}
}
