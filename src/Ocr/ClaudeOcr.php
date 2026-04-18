<?php

namespace CleanMOMO\Ocr;

/**
 * ClaudeOcr — Provider OCR via Claude API (Anthropic) avec vision multimodale.
 *
 * Envoie l'image à Claude avec une instruction d'extraction de texte brut.
 * Particulièrement efficace pour les reçus Mobile Money avec mise en page complexe.
 *
 * Config attendue :
 *   claude_api_key   string   Clé API Anthropic (sk-ant-...)
 *   claude_model     string   Défaut : 'claude-haiku-4-5-20251001' (rapide + économique)
 *   claude_endpoint  string   Défaut : 'https://api.anthropic.com/v1/messages'
 */
class ClaudeOcr extends AbstractOcr
{
    const DEFAULT_MODEL    = 'claude-haiku-4-5-20251001';
    const DEFAULT_ENDPOINT = 'https://api.anthropic.com/v1/messages';
    const API_VERSION      = '2023-06-01';

    /** Prompt optimisé pour l'extraction de reçus MoMo/Orange */
    const EXTRACT_PROMPT = 'Extract all text from this Mobile Money receipt image exactly as it appears. '
        . 'Preserve every number, name, date, transaction ID, amount, fees, balance, and phone number. '
        . 'Return only the raw text, no commentary.';

    public function getName(): string { return 'claude'; }

    public function isConfigured(): bool
    {
        return !empty($this->config['claude_api_key']);
    }

    public function extractFromFile(string $image_path)
    {
        $img = $this->imageToBase64($image_path);
        if (!$img) return false;

        $endpoint = $this->config['claude_endpoint'] ?? self::DEFAULT_ENDPOINT;
        $model    = $this->config['claude_model']    ?? self::DEFAULT_MODEL;

        $payload = json_encode([
            'model'      => $model,
            'max_tokens' => 1024,
            'messages'   => [[
                'role'    => 'user',
                'content' => [
                    [
                        'type'   => 'image',
                        'source' => [
                            'type'       => 'base64',
                            'media_type' => $img['mime'],
                            'data'       => $img['base64'],
                        ],
                    ],
                    [
                        'type' => 'text',
                        'text' => self::EXTRACT_PROMPT,
                    ],
                ],
            ]],
        ]);

        $headers = [
            'x-api-key: '         . $this->config['claude_api_key'],
            'anthropic-version: ' . self::API_VERSION,
            'Content-Type: application/json',
        ];

        $raw = $this->httpPost($endpoint, $payload, $headers);
        if ($raw === false || $raw === '') return false;

        $data = json_decode($raw, true);
        if (!empty($data['error'])) return false;

        $text = $data['content'][0]['text'] ?? null;
        return ($text !== null && trim($text) !== '') ? (string)$text : false;
    }
}
