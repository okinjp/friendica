<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Module\WellKnown;

use Friendica\BaseModule;
use Friendica\DI;
use Friendica\Util\HTTPCache;

/**
 * OAuth 2.0 authorization server metadata for client discovery
 *
 * Only capabilities Friendica actually implements are advertised:
 * the coarse read/write/follow/push scopes, the authorization_code
 * and client_credentials grants, and client secret authentication
 * via POST body or HTTP Basic. There is no PKCE, userinfo endpoint
 * or fine-grained scope support to declare.
 *
 * @see https://www.rfc-editor.org/rfc/rfc8414
 */
class OAuthAuthorizationServer extends BaseModule
{
	/**
	 * @throws \Friendica\Network\HTTPException\InternalServerErrorException
	 */
	protected function rawContent(array $request = []): never
	{
		$baseUrl = DI::baseUrl();

		$metadata = [
			'issuer'                                      => $baseUrl . '/',
			'authorization_endpoint'                      => $baseUrl . '/oauth/authorize',
			'token_endpoint'                              => $baseUrl . '/oauth/token',
			'revocation_endpoint'                         => $baseUrl . '/oauth/revoke',
			'scopes_supported'                            => ['read', 'write', 'follow', 'push'],
			'response_types_supported'                    => ['code'],
			'response_modes_supported'                    => ['query'],
			'grant_types_supported'                       => ['authorization_code', 'client_credentials'],
			'token_endpoint_auth_methods_supported'       => ['client_secret_basic', 'client_secret_post'],
			'revocation_endpoint_auth_methods_supported'  => ['client_secret_post'],
			'app_registration_endpoint'                   => $baseUrl . '/api/v1/apps',
		];

		header(sprintf('Cache-Control: max-age=%d, public, immutable', HTTPCache::DISCOVERY_MAX_AGE));
		$this->earlyJsonExit($metadata);
	}
}
