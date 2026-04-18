<?php

namespace CleanMOMO\Ocr;

/**
 * MistralOcr — Provider OCR via Mistral AI (mistral-ocr-latest).
 *
 * Config attendue :
 *   mistral_api_key   string   Clé API Mistral
 *   mistral_model     string   Défaut : 'mistral-ocr-latest'
 *   mistral_endpoint  string   Défaut : 'https://api.mistral.ai/v1/ocr'
 */
class MistralOcr extends AbstractOcr
{
    public function getName(): string { return 'mistral'; }

    public function isConfigured(): bool
    {
        return !empty($this->config['mistral_api_key']);
    }

    public function extractFromFile(string $image_path)
    {
        $img = $this->imageToBase64($image_path);
        if (!$img) return false;

        $endpoint = $this->config['mistral_endpoint'] ?? 'https://api.mistral.ai/v1/ocr';
        $model    = $this->config['mistral_model']    ?? 'mistral-ocr-latest';

        $payload = json_encode([
            'model'    => $model,
            'document' => ['type' => 'image_url', 'image_url' => $img['data_uri']],
        ]);

        $headers = [
            'Authorization: Bearer ' . $this->config['mistral_api_key'],
            'Content-Type: application/json',
        ];

        $raw = $this->httpPost($endpoint, $payload, $headers);
        if ($raw === false || $raw === '') return false;

        $data = json_decode($raw, true);
        if (!empty($data['error'])) return false;

        $markdown = $data['pages'][0]['markdown'] ?? null;
        return ($markdown !== null && trim($markdown) !== '') ? (string)$markdown : false;
    }
}
