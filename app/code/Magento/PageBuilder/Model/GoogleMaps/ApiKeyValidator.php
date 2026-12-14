<?php
/**
 * Copyright 2018 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\PageBuilder\Model\GoogleMaps;

use Laminas\Http\Request;
use Magento\Framework\App\ObjectManager;
use Magento\Framework\HTTP\Adapter\CurlFactory;

class ApiKeyValidator
{
    public const GOOGLE_MAPS_EMBED_URL = 'https://www.google.com/maps/embed/v1/place?key=%s&q=Austin+TX';

    private const REQUEST_TIMEOUT = 10;

    /**
     * cURL adapter factory.
     *
     * @var CurlFactory
     */
    private readonly CurlFactory $curlFactory;

    /**
     * Initialize the cURL adapter factory.
     *
     * @param CurlFactory|null $curlFactory
     */
    public function __construct(?CurlFactory $curlFactory = null)
    {
        $this->curlFactory = $curlFactory ?? ObjectManager::getInstance()->get(CurlFactory::class);
    }

    /**
     * Send test request to Google Maps and return response
     *
     * The status comes from libcurl rather than the first status line, so informational responses
     * such as 103 Early Hints and the CONNECT reply of an HTTPS proxy do not replace the final status.
     *
     * @param string $apiKey
     * @return array
     */
    public function validate(string $apiKey): array
    {
        $testUrl = sprintf(self::GOOGLE_MAPS_EMBED_URL, urlencode($apiKey));
        $curl = ($this->curlFactory ??= ObjectManager::getInstance()->get(CurlFactory::class))->create();
        $curl->setOptions(['timeout' => self::REQUEST_TIMEOUT, 'header' => false]);
        $curl->write(Request::METHOD_GET, $testUrl);
        $responseBody = $curl->read();
        if ($curl->getErrno()) {
            return [
                'responseMessage' => $curl->getError(),
                'success' => false
            ];
        }
        $responseCode = (int)$curl->getInfo(CURLINFO_HTTP_CODE);

        return [
            'responseMessage' => $responseCode !== 200 ? $responseBody : '',
            'success' => $responseCode === 200
        ];
    }
}
