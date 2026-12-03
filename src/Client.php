<?php

declare(strict_types=1);

namespace EmailAlias;

class Client
{
    private string $apiKey;
    private string $baseUrl;
    private int $timeoutSeconds;

    public function __construct(
        string $apiKey,
        string $baseUrl = 'https://emailalias.io',
        int $timeoutSeconds = 30
    ) {
        if ($apiKey === '') {
            throw new \InvalidArgumentException('apiKey is required');
        }
        $this->apiKey = $apiKey;
        $this->baseUrl = rtrim($baseUrl, '/');
        $this->timeoutSeconds = $timeoutSeconds;
    }

    // ── Low-level transport ──────────────────────────────────────────────
    /**
     * @param array<string, mixed>|null $body
     * @return mixed
     */
    private function request(string $method, string $path, ?array $body = null)
    {
        $ch = curl_init($this->baseUrl . $path);
        if ($ch === false) {
            throw new EmailAliasException('Failed to initialise cURL');
        }

        $headers = [
            'Authorization: Bearer ' . $this->apiKey,
            'Accept: application/json',
        ];

        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, $this->timeoutSeconds);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);

        if ($body !== null) {
            $headers[] = 'Content-Type: application/json';
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_SLASHES));
        }

        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);

        $raw = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($raw === false) {
            throw new EmailAliasException('Network error: ' . $err);
        }

        if ($status === 204) {
            return null;
        }

        $decoded = json_decode((string) $raw, true);
        if (!is_array($decoded)) {
            $decoded = ['detail' => (string) $raw];
        }

        if ($status >= 200 && $status < 300) {
            return $decoded;
        }

        $detail = $decoded['detail'] ?? json_encode($decoded);
        $message = is_string($detail) ? $detail : json_encode($detail);

        switch ($status) {
            case 401:
                throw new AuthenticationException($message, $status);
            case 404:
                throw new NotFoundException($message, $status);
            case 429:
                throw new RateLimitException($message, $status);
            default:
                throw new EmailAliasException($message, $status);
        }
    }

    // ── Aliases ───────────────────────────────────────────────────────────
    /** @return array<int, array<string, mixed>> */
    public function listAliases(): array
    {
        return $this->request('GET', '/api/aliases');
    }

    /**
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function createAlias(array $options = []): array
    {
        $body = array_merge(['alias_type' => 'random'], $options);
        return $this->request('POST', '/api/aliases', $body);
    }

    /**
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function updateAlias(string $aliasId, array $options): array
    {
        return $this->request('PATCH', '/api/aliases/' . $aliasId, $options);
    }

    /**
     * Schedule a display-name change for an alias (Premium-only).
     *
     * Edits go through a 24-hour cooldown — the new value lands in
     * `display_name_pending` and promotes to `display_name` 24h after the
     * most recent edit. Capped at 3 edits per rolling 24h per alias. Pass
     * `null` to clear the name; clearing follows the same cooldown.
     *
     * Brand-impersonation patterns (PayPal, Apple, banks, etc.) are
     * rejected with 400 after homoglyph/leetspeak normalisation.
     *
     * @return array<string, mixed>
     */
    public function updateAliasDisplayName(string $aliasId, ?string $displayName): array
    {
        return $this->request(
            'PATCH',
            '/api/aliases/' . $aliasId . '/display-name',
            ['display_name' => $displayName]
        );
    }

    /** Delete an alias. It stays in Recently deleted for 30 days (see restoreAlias). */
    public function deleteAlias(string $aliasId): void
    {
        $this->request('DELETE', '/api/aliases/' . $aliasId);
    }

    /** @return array<int, array<string, mixed>> */
    public function listAvailableDomains(): array
    {
        return $this->request('GET', '/api/aliases/domains');
    }

    // ── Destinations ──────────────────────────────────────────────────────
    /** @return array<int, array<string, mixed>> */
    public function listDestinations(): array
    {
        return $this->request('GET', '/api/destinations');
    }

    /** @return array<string, mixed> */
    public function addDestination(string $email): array
    {
        return $this->request('POST', '/api/destinations', ['email' => $email]);
    }

    /** @return array<string, mixed> */
    public function resendDestinationVerification(string $destinationId): array
    {
        return $this->request('POST', '/api/destinations/' . $destinationId . '/resend');
    }

    public function deleteDestination(string $destinationId): void
    {
        $this->request('DELETE', '/api/destinations/' . $destinationId);
    }

    // ── Send email ────────────────────────────────────────────────────────
    /**
     * Send from an alias on your own custom domain to someone who has already
     * emailed that alias (see listAliasContacts). Needs Premium paid for at
     * least 3 days; new accounts start at 10 emails a day.
     *
     * @return array<string, mixed>
     */
    public function sendEmail(
        string $aliasId,
        string $toEmail,
        string $subject,
        string $body,
        ?string $htmlBody = null
    ): array {
        $payload = [
            'alias_id' => $aliasId,
            'to_email' => $toEmail,
            'subject' => $subject,
            'body' => $body,
        ];
        if ($htmlBody !== null) {
            $payload['html_body'] = $htmlBody;
        }
        return $this->request('POST', '/api/send-email', $payload);
    }

    // ── Custom Domains ────────────────────────────────────────────────────
    /** @return array<int, array<string, mixed>> */
    public function listDomains(): array
    {
        return $this->request('GET', '/api/domains');
    }

    /** @return array<string, mixed> */
    public function addDomain(string $domainName): array
    {
        return $this->request('POST', '/api/domains', ['domain_name' => $domainName]);
    }

    /** @return array<string, mixed> */
    public function verifyDomain(string $domainId): array
    {
        return $this->request('POST', '/api/domains/' . $domainId . '/verify');
    }

    public function deleteDomain(string $domainId): void
    {
        $this->request('DELETE', '/api/domains/' . $domainId);
    }

    /**
     * Enable or disable catch-all on a verified custom domain (Premium-only).
     *
     * When enabling, $destination must be the user's primary email or a verified
     * forwarding destination they own — that inbox receives every alias the
     * catch-all auto-creates. Defaults to the primary email when null. Disabling
     * clears the stored destination.
     *
     * @return array<string, mixed>
     */
    public function setCatchAll(string $domainId, bool $catchAll, ?string $destination = null): array
    {
        $body = ['catch_all' => $catchAll];
        if ($destination !== null) {
            $body['destination'] = $destination;
        }
        return $this->request('PATCH', '/api/domains/' . $domainId . '/catch-all', $body);
    }

    /**
     * Bulk-disable every active alias catch-all auto-created on a domain.
     *
     * Sets them inactive (forwarding stops) without deleting them, and leaves
     * hand-created aliases and the catch-all setting itself untouched.
     * Idempotent. Returns ['disabled' => <count>].
     *
     * @return array<string, mixed>
     */
    public function disableCatchAllAliases(string $domainId): array
    {
        return $this->request('POST', '/api/domains/' . $domainId . '/catch-all/disable-aliases');
    }

    // ── Analytics ─────────────────────────────────────────────────────────
    /** @return array<string, mixed> */
    public function getDashboardStats(): array
    {
        return $this->request('GET', '/api/analytics/dashboard');
    }

    /** @return array<string, mixed> */
    public function listLogs(int $page = 1, int $perPage = 25): array
    {
        return $this->request('GET', '/api/analytics/logs?page=' . $page . '&per_page=' . $perPage);
    }

    /** @return array<string, mixed> */
    public function listExposureEvents(int $page = 1, int $perPage = 25): array
    {
        return $this->request('GET', '/api/analytics/exposure?page=' . $page . '&per_page=' . $perPage);
    }

    // ── Recently deleted aliases, import, contacts ─────────────────────────
    /** @return array<int, array<string, mixed>> Recently deleted aliases (restorable for 30 days). */
    public function listDeletedAliases(): array
    {
        return $this->request('GET', '/api/aliases/deleted');
    }

    /** @return array<string, mixed> The restored alias. */
    public function restoreAlias(string $deletedId): array
    {
        return $this->request('POST', '/api/aliases/deleted/' . $deletedId . '/restore');
    }

    /** Delete a recently deleted alias for good, releasing the address now. */
    public function deleteAliasForever(string $deletedId): void
    {
        $this->request('DELETE', '/api/aliases/deleted/' . $deletedId);
    }

    /**
     * Import aliases on your own verified custom domains (Premium) from CSV or
     * JSON text. $dryRun = true (default) previews only. Up to 500 rows per
     * import and 5 imports a day.
     *
     * @return array<string, mixed>
     */
    public function importAliases(string $content, ?string $defaultDestination = null, bool $dryRun = true): array
    {
        $body = ['content' => $content, 'dry_run' => $dryRun];
        if ($defaultDestination !== null) {
            $body['default_destination'] = $defaultDestination;
        }
        return $this->request('POST', '/api/aliases/import', $body);
    }

    /** @return array<int, array<string, mixed>> Addresses this alias can send to. */
    public function listAliasContacts(string $aliasId, ?string $q = null, int $limit = 20): array
    {
        $params = ['limit' => $limit];
        if ($q !== null && $q !== '') {
            $params['q'] = $q;
        }
        return $this->request('GET', '/api/aliases/' . $aliasId . '/contacts?' . http_build_query($params));
    }

    // ── Prefix rules (Premium, verified custom domains) ────────────────────
    /** @return array<int, array<string, mixed>> */
    public function listDomainPrefixes(string $domainId): array
    {
        return $this->request('GET', '/api/domains/' . $domainId . '/prefixes');
    }

    /**
     * Mail to prefix/anything@domain creates an alias on its first email.
     *
     * @param array<int, string>|null $extraDestinations
     * @return array<string, mixed>
     */
    public function addDomainPrefix(string $domainId, string $prefix, ?string $destinationEmail = null, ?array $extraDestinations = null): array
    {
        $body = ['prefix' => $prefix];
        if ($destinationEmail !== null) {
            $body['destination_email'] = $destinationEmail;
        }
        if ($extraDestinations !== null) {
            $body['extra_destinations'] = $extraDestinations;
        }
        return $this->request('POST', '/api/domains/' . $domainId . '/prefixes', $body);
    }

    /**
     * @param array<string, mixed> $patch destination_email, extra_destinations and/or active
     * @return array<string, mixed>
     */
    public function updateDomainPrefix(string $domainId, string $prefixId, array $patch): array
    {
        return $this->request('PATCH', '/api/domains/' . $domainId . '/prefixes/' . $prefixId, $patch);
    }

    public function deleteDomainPrefix(string $domainId, string $prefixId): void
    {
        $this->request('DELETE', '/api/domains/' . $domainId . '/prefixes/' . $prefixId);
    }

    // ── Sender filters (Premium) ───────────────────────────────────────────
    /** @return array<string, mixed> ['allow' => [...], 'block' => [...]] */
    public function listSenderFilters(): array
    {
        return $this->request('GET', '/api/sender-filters');
    }

    /**
     * Allow or block an address or domain; $aliasId limits a block to one alias.
     *
     * @return array<string, mixed>
     */
    public function addSenderFilter(string $pattern, string $listType, ?string $aliasId = null): array
    {
        $body = ['pattern' => $pattern, 'list_type' => $listType];
        if ($aliasId !== null) {
            $body['alias_id'] = $aliasId;
        }
        return $this->request('POST', '/api/sender-filters', $body);
    }

    public function deleteSenderFilter(string $filterId): void
    {
        $this->request('DELETE', '/api/sender-filters/' . $filterId);
    }

    // ── Mail rules and webhooks (Premium) ──────────────────────────────────
    /** @return array<int, array<string, mixed>> */
    public function listRules(): array
    {
        return $this->request('GET', '/api/rules');
    }

    /**
     * @param array<int, array<string, string>> $conditions [['field' => 'subject', 'op' => 'contains', 'value' => '...'], ...]
     * @param array<int, array<string, string>> $actions    [['type' => 'block'|'forward_to'|'subject_prefix'|'webhook', 'value' => '...'], ...]
     * @return array<string, mixed>
     */
    public function createRule(string $name, array $conditions, array $actions, string $matchMode = 'all', bool $active = true): array
    {
        return $this->request('POST', '/api/rules', [
            'name' => $name,
            'active' => $active,
            'match_mode' => $matchMode,
            'conditions' => $conditions,
            'actions' => $actions,
        ]);
    }

    /**
     * @param array<string, mixed> $patch any of name, active, match_mode, conditions, actions
     * @return array<string, mixed>
     */
    public function updateRule(string $ruleId, array $patch): array
    {
        return $this->request('PATCH', '/api/rules/' . $ruleId, $patch);
    }

    public function deleteRule(string $ruleId): void
    {
        $this->request('DELETE', '/api/rules/' . $ruleId);
    }

    /**
     * Set the order rules run in; pass every rule id exactly once.
     *
     * @param array<int, string> $ruleIds
     * @return array<int, array<string, mixed>>
     */
    public function reorderRules(array $ruleIds): array
    {
        return $this->request('POST', '/api/rules/reorder', ['ids' => array_values($ruleIds)]);
    }

    /** @return array<string, mixed> */
    public function rotateRuleSecret(string $ruleId): array
    {
        return $this->request('POST', '/api/rules/' . $ruleId . '/rotate-secret');
    }

    /** @return array<string, mixed> ['results' => [['url' => ..., 'result' => ...]]] */
    public function testRuleWebhook(string $ruleId): array
    {
        return $this->request('POST', '/api/rules/' . $ruleId . '/test-webhook');
    }

    /**
     * Check that a rule webhook really came from EmailAlias. Pass the rule's
     * webhook_secret, the X-EmailAlias-Timestamp and X-EmailAlias-Signature
     * headers, and the RAW request body (file_get_contents('php://input')).
     * Returns false for a wrong signature or a timestamp older than
     * $toleranceSeconds (null skips that check).
     */
    public static function verifyWebhookSignature(string $secret, string $timestamp, string $body, string $signature, ?int $toleranceSeconds = 300): bool
    {
        if ($toleranceSeconds !== null) {
            if (!ctype_digit($timestamp) || abs(time() - (int) $timestamp) > $toleranceSeconds) {
                return false;
            }
        }
        $expected = 'sha256=' . hash_hmac('sha256', $timestamp . '.' . $body, $secret);
        return hash_equals($expected, $signature);
    }

    // ── Log actions ────────────────────────────────────────────────────────
    /** @return array<string, mixed> */
    public function getLog(string $logId): array
    {
        return $this->request('GET', '/api/analytics/logs/' . $logId);
    }

    /** @return array<string, mixed> Deliver an email blocked as spam that is still held (15 days). */
    public function releaseHeldEmail(string $logId): array
    {
        return $this->request('POST', '/api/analytics/logs/' . $logId . '/release');
    }

    /** @return array<string, mixed> Resend a failed forward from its kept copy. */
    public function resendFailedEmail(string $logId): array
    {
        return $this->request('POST', '/api/analytics/logs/' . $logId . '/resend');
    }

    public function deleteLog(string $logId): void
    {
        $this->request('DELETE', '/api/analytics/logs/' . $logId);
    }

    /**
     * Delete up to 500 log entries.
     *
     * @param array<int, string> $logIds
     * @return array<string, mixed> ['deleted' => n]
     */
    public function deleteLogs(array $logIds): array
    {
        return $this->request('POST', '/api/analytics/logs/delete-bulk', ['ids' => array_values($logIds)]);
    }
}
