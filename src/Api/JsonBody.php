<?php

declare(strict_types=1);

namespace App\Api;

use Symfony\Component\HttpFoundation\Request;

/**
 * Parses the raw request body as a JSON object, 400ing Pagar.me style.
 */
final class JsonBody
{
    public static function parse(Request $request): array
    {
        $content = $request->getContent();
        if ($content === '') {
            throw new GatewayException('request body must be valid JSON', 400);
        }

        try {
            $decoded = json_decode($content, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new GatewayException('request body must be valid JSON', 400);
        }

        if (!is_array($decoded)) {
            throw new GatewayException('request body must be a JSON object', 400);
        }

        return $decoded;
    }
}
