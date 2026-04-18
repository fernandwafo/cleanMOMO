<?php

namespace CleanMOMO\Ocr;

/**
 * GoogleVisionOcr — Provider OCR via Google Cloud Vision (DOCUMENT_TEXT_DETECTION).
 *
 * Authentification par clé API (simple key, pas OAuth).
 * Pour activer : Google Cloud Console → Cloud Vision API → Créer une clé API.
 *
 * Config attendue :
 *   google_vision_api_key  string   Clé API Google Cloud
 *   google_vision_endpoint string   Défaut : 'https://vision.googleapis.com/v1/images:annotate'
 */
class GoogleVisionOcr extends AbstractOcr
{
    public function getName(): string { return 'google_vision'; }

    public function isConfigured(): bool
    {
        return !empty($this->config['google_vision_api_key']);
    }

    public function extractFromFile(string $image_path)
    {
        $img = $this->imageToBase64($image_path);
        if (!$img) return false;

        $base_url = $this->config['google_vision_endpoint']
            ?? 'https://vision.googleapis.com/v1/images:annotate';
        $url = $base_url . '?key=' . urlencode($this->config['google_vision_api_key']);

        $payload = json_encode([
            'requests' => [[
                'image'    => ['content' => $img['base64']],
                'features' => [['type' => 'DOCUMENT_TEXT_DETECTION', 'maxResults' => 1]],
                'imageContext' => ['languageHints' => ['fr', 'en']],
            ]],
        ]);

        $headers = ['Content-Type: application/json'];

        $raw = $this->httpPost($url, $payload, $headers);
        if ($raw === false || $raw === '') return false;

        $data = json_decode($raw, true);
        if (!empty($data['error'])) return false;

        $text = $data['responses'][0]['fullTextAnnotation']['text'] ?? null;
        return ($text !== null && trim($text) !== '') ? (string)$text : false;
    }
}
