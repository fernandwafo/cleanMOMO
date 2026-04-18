<?php

namespace CleanMOMO\Ocr;

/**
 * OcrSpaceOcr — Provider OCR via OCR.space (api.ocr.space).
 *
 * API gratuite (clé "helloworld" pour tests, clé payante pour la prod).
 *
 * Config attendue :
 *   ocr_space_api_key   string   Clé API OCR.space
 *   ocr_space_language  string   Défaut : 'fre' (français)
 *   ocr_space_endpoint  string   Défaut : 'https://api.ocr.space/parse/image'
 */
class OcrSpaceOcr extends AbstractOcr
{
    public function getName(): string { return 'ocr_space'; }

    public function isConfigured(): bool
    {
        return !empty($this->config['ocr_space_api_key']);
    }

    public function extractFromFile(string $image_path)
    {
        $img = $this->imageToBase64($image_path);
        if (!$img) return false;

        $endpoint = $this->config['ocr_space_endpoint'] ?? 'https://api.ocr.space/parse/image';
        $language = $this->config['ocr_space_language']  ?? 'fre';

        $payload = http_build_query([
            'apikey'      => $this->config['ocr_space_api_key'],
            'base64Image' => $img['data_uri'],
            'language'    => $language,
            'isTable'     => 'false',
            'detectOrientation' => 'true',
            'scale'       => 'true',
            'OCREngine'   => '2',   // moteur amélioré pour les reçus
        ]);

        $headers = ['Content-Type: application/x-www-form-urlencoded'];

        $raw = $this->httpPost($endpoint, $payload, $headers);
        if ($raw === false || $raw === '') return false;

        $data = json_decode($raw);
        if (empty($data) || !empty($data->IsErroredOnProcessing)) return false;

        $text = $data->ParsedResults[0]->ParsedText ?? null;
        return ($text !== null && trim($text) !== '') ? (string)$text : false;
    }
}
