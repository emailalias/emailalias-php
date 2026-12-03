# emailalias-php

Official PHP client for the [EmailAlias.io](https://emailalias.io) REST API.

API access is a **Premium** feature. Generate a key from **Settings → API Keys** in the web dashboard.

## Install

```bash
composer require emailalias/emailalias
```

Requires PHP **8.1+** and the `curl` + `json` extensions.

## Quick start

```php
<?php
require 'vendor/autoload.php';

use EmailAlias\Client;

$client = new Client(getenv('EMAILALIAS_API_KEY'));

// Create an alias
$alias = $client->createAlias([
    'alias_type' => 'random',
    'label' => 'Shopping',
]);
echo $alias['alias_email'] . PHP_EOL; // e.g. "x7k9m@email91.com"

// List aliases
foreach ($client->listAliases() as $a) {
    echo $a['alias_email'] . ' → ' . $a['destination_email'] . PHP_EOL;
}

// Forward to a verified additional destination
$workAlias = $client->createAlias([
    'alias_type' => 'custom',
    'custom_code' => 'work-signup',
    'label' => 'Work',
    'destination_email' => 'work@mycompany.com', // must be verified on your account
]);

// Send email from an alias
// Reply from an alias on your own custom domain (Premium) to someone who has
// already emailed it. listAliasContacts() returns the allowed recipients.
$contacts = $client->listAliasContacts($alias['id']);
$client->sendEmail(
    aliasId: $alias['id'],
    toEmail: $contacts[0]['email'],
    subject: 'Hello',
    body: 'Sent from my alias.'
);

// Disable an alias
$client->updateAlias($alias['id'], ['active' => false]);
```

## Error handling

```php
use EmailAlias\Client;
use EmailAlias\AuthenticationException;
use EmailAlias\RateLimitException;
use EmailAlias\EmailAliasException;

try {
    $client->listAliases();
} catch (AuthenticationException $e) {
    // Invalid key, or account no longer Premium
} catch (RateLimitException $e) {
    // Too many requests (60 a minute per API key): wait for the Retry-After
    // header (seconds) when present, then retry
} catch (EmailAliasException $e) {
    error_log($e->status . ': ' . $e->getMessage());
}
```

## Configuration

```php
$client = new Client(
    apiKey: 'ea_live_xxx',
    baseUrl: 'https://emailalias.io', // override for staging / self-host
    timeoutSeconds: 30
);
```

## Available methods

| Method | Endpoint |
|---|---|
| `listAliases()` | `GET /api/aliases` |
| `createAlias($options)` | `POST /api/aliases` |
| `updateAlias($id, $options)` | `PATCH /api/aliases/{id}` |
| `updateAliasDisplayName($id, $displayName)` | `PATCH /api/aliases/{id}/display-name` |
| `deleteAlias($id)` | `DELETE /api/aliases/{id}` |
| `listAvailableDomains()` | `GET /api/aliases/domains` |
| `listDestinations()` | `GET /api/destinations` |
| `addDestination($email)` | `POST /api/destinations` |
| `resendDestinationVerification($id)` | `POST /api/destinations/{id}/resend` |
| `deleteDestination($id)` | `DELETE /api/destinations/{id}` |
| `sendEmail($aliasId, $toEmail, $subject, $body, $htmlBody=null)` | `POST /api/send-email` |
| `listDomains()` | `GET /api/domains` |
| `addDomain($name)` | `POST /api/domains` |
| `verifyDomain($id)` | `POST /api/domains/{id}/verify` |
| `deleteDomain($id)` | `DELETE /api/domains/{id}` |
| `setCatchAll($id, $catchAll, $destination = null)` | `PATCH /api/domains/{id}/catch-all` |
| `disableCatchAllAliases($id)` | `POST /api/domains/{id}/catch-all/disable-aliases` |
| `getDashboardStats()` | `GET /api/analytics/dashboard` |
| `listLogs($page, $perPage)` | `GET /api/analytics/logs` |
| `listExposureEvents($page, $perPage)` | `GET /api/analytics/exposure` |
| `listDeletedAliases()` | `GET /api/aliases/deleted` |
| `restoreAlias($deletedId)` | `POST /api/aliases/deleted/{id}/restore` |
| `deleteAliasForever($deletedId)` | `DELETE /api/aliases/deleted/{id}` |
| `importAliases($content, $defaultDestination = null, $dryRun = true)` | `POST /api/aliases/import` |
| `listAliasContacts($aliasId, $q = null, $limit = 20)` | `GET /api/aliases/{id}/contacts` |
| `listDomainPrefixes($domainId)` | `GET /api/domains/{id}/prefixes` |
| `addDomainPrefix($domainId, $prefix, $destinationEmail = null, $extraDestinations = null)` | `POST /api/domains/{id}/prefixes` |
| `updateDomainPrefix($domainId, $prefixId, $patch)` | `PATCH /api/domains/{id}/prefixes/{prefix_id}` |
| `deleteDomainPrefix($domainId, $prefixId)` | `DELETE /api/domains/{id}/prefixes/{prefix_id}` |
| `listSenderFilters()` | `GET /api/sender-filters` |
| `addSenderFilter($pattern, $listType, $aliasId = null)` | `POST /api/sender-filters` |
| `deleteSenderFilter($filterId)` | `DELETE /api/sender-filters/{id}` |
| `listRules()` | `GET /api/rules` |
| `createRule($name, $conditions, $actions, $matchMode = 'all', $active = true)` | `POST /api/rules` |
| `updateRule($ruleId, $patch)` | `PATCH /api/rules/{id}` |
| `deleteRule($ruleId)` | `DELETE /api/rules/{id}` |
| `reorderRules($ruleIds)` | `POST /api/rules/reorder` |
| `rotateRuleSecret($ruleId)` | `POST /api/rules/{id}/rotate-secret` |
| `testRuleWebhook($ruleId)` | `POST /api/rules/{id}/test-webhook` |
| `getLog($logId)` | `GET /api/analytics/logs/{id}` |
| `releaseHeldEmail($logId)` | `POST /api/analytics/logs/{id}/release` |
| `resendFailedEmail($logId)` | `POST /api/analytics/logs/{id}/resend` |
| `deleteLog($logId)` | `DELETE /api/analytics/logs/{id}` |
| `deleteLogs($logIds)` | `POST /api/analytics/logs/delete-bulk` |

## Verifying rule webhooks

Mail rules can POST a signed JSON summary (never the email body) to your https URL. Check the signature with the rule's `webhook_secret` and the **raw** request body:

```php
$ok = \EmailAlias\Client::verifyWebhookSignature(
    $ruleWebhookSecret,
    $_SERVER['HTTP_X_EMAILALIAS_TIMESTAMP'] ?? '',
    file_get_contents('php://input'),
    $_SERVER['HTTP_X_EMAILALIAS_SIGNATURE'] ?? ''
);
```

Timestamps older than 5 minutes are rejected by default (pass `null` as the last argument to turn that off).

Full API reference: <https://emailalias.io/documentation>

## License

MIT
