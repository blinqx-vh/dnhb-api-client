<?php
declare(strict_types = 1);

namespace Dnhb\ApiClient\Auth;

use Dnhb\ApiClient\Contract\AuthInterface;
use Dnhb\ApiClient\Exception\ApiClientInvalidArgumentException;

/**
 * Class Auth
 *
 * @package Dnhb\ApiClient\Auth
 */
final class Auth implements AuthInterface
{
    /** @var string */
    private $key;
    /** @var string */
    private $value;

    /**
     * Auth constructor.
     *
     * @param string $key
     * @param string $value
     */
    private function __construct(string $key, string $value)
    {
        $this->key = $key;
        $this->value = $value;
    }

    /**
     * @param string $apiKey
     *
     * @return AuthInterface
     * @throws ApiClientInvalidArgumentException
     */
    public static function apiKey(string $apiKey): AuthInterface
    {
        $apiKey = trim($apiKey);

        if (preg_match('/[\x00-\x1F\x7F]/', $apiKey) === 1) {
            throw new ApiClientInvalidArgumentException('The API key contains invalid characters');
        }

        return new self(self::TYPE_APIKEY, $apiKey);
    }

    /**
     * @param string $token
     *
     * @return AuthInterface
     */
    public static function token(string $token): AuthInterface
    {
        return new self(self::TYPE_JWT, $token);
    }

    /**
     * @return string
     */
    public function getKey(): string
    {
        return $this->key;
    }

    /**
     * @return string
     */
    public function getValue(): string
    {
        return $this->value;
    }
}