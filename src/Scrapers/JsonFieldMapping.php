<?php

declare(strict_types=1);

namespace IlmLV\ProxyScraper\Scrapers;

use IlmLV\ProxyScraper\Arr;
use IlmLV\ProxyScraper\Exceptions\ScraperException;

/**
 * Shared JSON field-name configuration for the JSON scrapers: which keys in each
 * proxy object hold the host, port and protocol. Override per source as needed.
 *
 * $errorProperty is the dot-notation path (e.g. 'error' or 'meta.error') of the
 * field an API uses to report an error inside a successful (HTTP 200) response.
 * When set and that field holds a non-empty value, the response is rejected with
 * a ScraperException carrying the reported error. Null disables the check.
 */
trait JsonFieldMapping
{
    protected string $hostProperty = 'ip';
    protected string $portProperty = 'port';
    protected string $protocolProperty = 'protocol';
    protected ?string $errorProperty = null;

    /**
     * Throw when the decoded response carries a non-empty value at $errorProperty.
     * Empty values (null, false, '', []) count as "no error", so envelopes such as
     * {"errors": [], "data": [...]} pass through.
     *
     * @throws ScraperException
     */
    private function throwOnReportedError(mixed $json): void
    {
        if ($this->errorProperty === null) {
            return;
        }

        $error = Arr::get($json, $this->errorProperty);
        if ($error === null || $error === false || $error === '' || $error === []) {
            return;
        }

        throw new ScraperException(
            'Source reported error: ' . (is_scalar($error) ? (string) $error : json_encode($error))
        );
    }
}
