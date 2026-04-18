# CleanMOMO — Mobile Money Cameroun SDK

SDK PHP de vérification de reçus Mobile Money Cameroun.
Supporte **MTN MoMo** et **Orange Money**, via screenshot (OCR) ou texte SMS copié-collé.

## Installation

```bash
composer require fernandwafo/clean-momo
```

Requiert PHP ≥ 7.4. Aucune dépendance framework.

---

## Configuration

Copier `config.example.php` → `config.php` et renseigner vos valeurs :

```php
$config = [
    // OCR providers à essayer dans l'ordre (fallback automatique)
    'ocr_providers'        => ['mistral', 'ocr_space', 'google_vision', 'claude', 'tesseract'],

    'mistral_api_key'      => 'sk-...',
    'ocr_space_api_key'    => '',
    'google_vision_api_key'=> '',
    'claude_api_key'       => '',

    // Votre compte destinataire
    'account_owner_name'   => 'WAFO FERNAND',
    'account_phone_mtn'    => '237671234567',
    'account_phone_orange' => '693456789',

    // Anti-rejeu — charger depuis votre BDD
    'last_mtn_txn_id'      => 0,
    'last_orange_txn_id'   => '',
];
```

Voir [config.example.php](config.example.php) pour la liste complète des options.

---

## Usage — PHP générique (CI3, CI4, Symfony…)

```php
use CleanMOMO\MomoVerifier;

$verifier = new MomoVerifier($config);

// Depuis une image
$result = $verifier->verifyScreenshot('/chemin/vers/recu.jpg');

// Depuis un texte SMS copié-collé
$result = $verifier->verifyText('Vous avez recu 5000 XAF de JEAN DUPONT...');

if ($result['authentic']) {
    echo "Paiement VALIDE — " . $result['extracted']['amount'] . " XAF";
} else {
    echo "Reçu rejeté : " . $result['message'];
}
```

---

## Usage — Laravel (auto-discovery)

Le ServiceProvider est enregistré automatiquement.

```bash
php artisan vendor:publish --tag=clean-momo-config
```

Renseigner `config/clean_momo.php`, puis :

```php
use CleanMOMO\Laravel\Facades\MomoAuth;

$result = MomoAuth::verifyScreenshot(storage_path('receipts/recu.jpg'));
$result = MomoAuth::verifyText($request->input('sms_text'));
```

---

## Format de retour

```php
[
    'decision'     => 'VALID' | 'SUSPICIOUS' | 'REJECTED' | 'UNREADABLE' | 'ERROR',
    'authentic'    => true | false,
    'operator'     => 'MTN' | 'ORANGE' | 'UNKNOWN',
    'final_score'  => 95,          // /100
    'source_type'  => 'screenshot' | 'text_copy',
    'ocr_provider' => 'mistral',   // provider OCR utilisé (null si text_copy)
    'txn_type'     => 'credit' | 'debit' | 'unknown',
    'extracted'    => [
        'txn_id'         => '16513804928',
        'amount'         => 5000.0,
        'fees'           => 10.0,
        'net_amount'     => 5010.0,  // Orange seulement
        'sender_name'    => 'JEAN DUPONT',
        'sender_phone'   => '237671234567',
        'receiver_name'  => null,
        'receiver_phone' => null,
        'datetime'       => '2026-04-19 10:00:00',
        'new_balance'    => 12000.0,
    ],
    'checks'   => [ /* détail AUTH-1..AUTH-7 */ ],
    'flags'    => [ /* avertissements non bloquants */ ],
    'message'  => 'Reçu authentifié (score 95/100).',
    'ocr_tried'=> [ /* providers essayés + statut */ ],
]
```

### Décisions

| Décision | Condition |
|---|---|
| `VALID` | Score ≥ 80 **et** source = screenshot |
| `SUSPICIOUS` | Score 50–79 **ou** source = text_copy |
| `REJECTED` | Score < 50 **ou** un check critique échoue |
| `UNREADABLE` | Champs critiques manquants (txn_id, amount) |
| `ERROR` | Fichier introuvable ou OCR total échoué |

### Scoring

| Check | Pénalité |
|---|---|
| Date (AUTH-1) | −50 pts (critique) |
| Identité destinataire (AUTH-2) | −50 pts (critique) |
| Format TXN ID (AUTH-3a) | −50 pts (critique) |
| Séquentialité TXN ID (AUTH-3b) | −50 pts (critique) |
| Structure du message (AUTH-4) | −20 pts |
| Format téléphone (AUTH-5) | −15 pts |
| Cohérence montant net Orange (AUTH-6) | −15 pts |
| Sanité montant (AUTH-7) | −10 pts |
| Bonus tous checks OK + screenshot | +10 pts |

---

## OCR Providers supportés

| Provider | Type | Notes |
|---|---|---|
| `mistral` | Cloud | Meilleure précision, recommandé |
| `ocr_space` | Cloud | Clé gratuite disponible |
| `google_vision` | Cloud | Très fiable |
| `claude` | Cloud | Vision Anthropic |
| `tesseract` | Local | Aucune API, fallback hors-ligne |

---

## Licence

MIT — © Fernand WAFO
