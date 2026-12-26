<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCP {
	interface IRequest {}
	interface IAppConfig {
		public function deleteKey(string $app, string $key): void;
	}
	interface IL10N {
		public function t(string $text): string;
	}
}

namespace OCP\Settings {
	interface IDelegatedSettings {
		public function getForm(): \OCP\AppFramework\Http\TemplateResponse;
		public function getSection(): string;
		public function getPriority(): int;
	}
}

namespace OCP\AppFramework {
	class Controller {
		public function __construct(string $appName, \OCP\IRequest $request) {}
	}
}

namespace OCP\AppFramework\Http {
	class DataResponse {
		public function __construct(public array $data = [], public int $status = 200) {}
	}
}

namespace OCP\AppFramework\Http\Attribute {
	#[\Attribute(\Attribute::TARGET_METHOD)]
	class AuthorizedAdminSetting {
		public function __construct(public string $settings) {}
	}
	#[\Attribute(\Attribute::TARGET_METHOD)]
	class PasswordConfirmationRequired {}
}

namespace OCA\LdapWriteSupport\AppInfo {
	class Application {
		public const APP_ID = 'ldap_write_support';
	}
}

namespace {
	require_once __DIR__ . '/../lib/Settings/Admin.php';
	require_once __DIR__ . '/../lib/Controller/SettingsController.php';

	$check = static function (bool $condition, string $message): void {
		if (!$condition) {
			throw new \RuntimeException($message);
		}
	};
	$settings = (new \ReflectionClass(\OCA\LdapWriteSupport\Settings\Admin::class))->newInstanceWithoutConstructor();
	$l10n = new class implements \OCP\IL10N {
		public function t(string $text): string {
			return $text;
		}
	};
	(new \ReflectionProperty($settings, 'l10n'))->setValue($settings, $l10n);
	$check($settings->getName() === 'Writing', 'The delegated setting must have a distinct name');
	$allowed = $settings->getAuthorizedAppConfig();
	$check($allowed['ldap_write_support'] === [
		'template.user', 'template.group', 'template.group.automatic', 'createRequireActorFromLdap', 'createPreventFallback',
		'hasAvatarPermission', 'hasPasswordPermission', 'useUnicodePassword',
	], 'Delegation must allow exactly the displayed app settings');
	$check($allowed['core'] === ['newUser.requireEmail', 'newUser.generateUserID'], 'Delegation must allow exactly the displayed core settings');

	$method = new \ReflectionMethod(\OCA\LdapWriteSupport\Controller\SettingsController::class, 'resetUserTemplate');
	$authorization = $method->getAttributes(\OCP\AppFramework\Http\Attribute\AuthorizedAdminSetting::class);
	$check(count($authorization) === 1 && $authorization[0]->newInstance()->settings === \OCA\LdapWriteSupport\Settings\Admin::class, 'Reset must require the delegated setting');
	$check(count($method->getAttributes(\OCP\AppFramework\Http\Attribute\PasswordConfirmationRequired::class)) === 1, 'Reset must require password confirmation');

	$config = new class implements \OCP\IAppConfig {
		public array $deleted = [];
		public function deleteKey(string $app, string $key): void {
			$this->deleted[] = [$app, $key];
		}
	};
	$controller = new \OCA\LdapWriteSupport\Controller\SettingsController(new class implements \OCP\IRequest {}, $config);
	$check($controller->resetUserTemplate()->status === 200, 'User reset');
	$check($config->deleted === [
		['ldap_write_support', 'template.user'],
	], 'Only template keys may be deleted');
	echo "Settings delegation tests passed\n";
}
