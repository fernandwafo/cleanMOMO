<?php

namespace CleanMOMO;

/**
 * MomoAuthChecker — Moteur de scoring et d'authentification
 *
 * Implémente les checks AUTH-1 à AUTH-7 pour MTN MoMo et Orange Money Cameroun.
 * Aucune dépendance framework.
 */
class MomoAuthChecker
{
    const PENALTY_CRITICAL = 50;
    const PENALTY_STRUCTURE = 20;
    const PENALTY_PHONE     = 15;
    const PENALTY_NET       = 15;
    const PENALTY_AMOUNT    = 10;
    const BONUS_ALL_PASS    = 10;

    private $cfg;

    /**
     * @param array $config  Clés : account_owner_name, account_phone_mtn,
     *                              account_phone_orange, last_mtn_txn_id,
     *                              last_orange_txn_id, today_date
     */
    public function __construct(array $config)
    {
        $this->cfg = array_merge([
            'account_owner_name'   => '',
            'account_phone_mtn'    => '',
            'account_phone_orange' => '',
            'last_mtn_txn_id'      => 0,
            'last_orange_txn_id'   => '',
            'today_date'           => date('Y-m-d'),
        ], $config);
    }

    /**
     * Lance tous les checks et retourne la décision finale.
     *
     * @param  array  $parsed       Résultat de MomoParser::parse()
     * @param  string $source_type  'screenshot' | 'text_copy'
     * @return array
     */
    public function check(array $parsed, $source_type)
    {
        $operator = $parsed['operator'] ?? 'UNKNOWN';

        if ($operator === 'UNKNOWN') {
            return $this->_result('REJECTED', $operator, 0, $source_type, $parsed, [], ['Opérateur non reconnu']);
        }
        if (empty($parsed['txn_id']) || $parsed['amount'] === null) {
            return $this->_result('UNREADABLE', $operator, 0, $source_type, $parsed, [], ['Champs critiques manquants (txn_id, amount)']);
        }

        $base_score    = ($source_type === 'screenshot') ? 100 : 70;
        $penalty       = 0;
        $flags         = [];
        $checks        = [];
        $critical_fail = false;

        // AUTH-1 : Date
        $checks['date_match'] = $c = $this->_checkDate($parsed, $operator);
        if ($c['status'] === 'fail') { $penalty += self::PENALTY_CRITICAL; $critical_fail = true; }
        if ($c['status'] === 'warn') { $flags[] = $c['detail']; }

        // AUTH-2 : Identité
        $checks['identity_match'] = $c = $this->_checkIdentity($parsed, $operator);
        if ($c['status'] === 'fail')  { $penalty += self::PENALTY_CRITICAL; $critical_fail = true; }
        if ($c['status'] === 'warn')  { $flags[] = $c['detail']; }

        // AUTH-3a : Format TXN ID
        $checks['txn_id_format'] = $c = $this->_checkTxnIdFormat($parsed, $operator);
        if ($c['status'] === 'fail') { $penalty += self::PENALTY_CRITICAL; $critical_fail = true; }

        // AUTH-3b : Séquentialité TXN ID
        $checks['txn_id_sequential'] = $c = $this->_checkTxnIdSequential($parsed, $operator);
        if ($c['status'] === 'fail') { $penalty += self::PENALTY_CRITICAL; $critical_fail = true; }

        // AUTH-4 : Structure du message
        $checks['msg_structure'] = $c = $this->_checkMsgStructure($parsed);
        if ($c['status'] === 'fail') { $penalty += self::PENALTY_STRUCTURE; }

        // AUTH-5 : Format téléphone
        $checks['phone_format'] = $c = $this->_checkPhoneFormat($parsed, $operator);
        if ($c['status'] === 'fail') { $penalty += self::PENALTY_PHONE; }

        // AUTH-6 : Cohérence montant net (Orange)
        $checks['net_amount_coherence'] = $c = $this->_checkNetAmount($parsed, $operator);
        if ($c['status'] === 'fail') { $penalty += self::PENALTY_NET; }

        // AUTH-7 : Sanité montant
        $checks['amount_sanity'] = $c = $this->_checkAmountSanity($parsed);
        if ($c['status'] === 'fail') { $penalty += self::PENALTY_AMOUNT; }
        if ($c['status'] === 'warn') { $flags[] = $c['detail']; }

        $all_pass = ($penalty === 0 && !$critical_fail);
        $bonus    = ($source_type === 'screenshot' && $all_pass) ? self::BONUS_ALL_PASS : 0;
        $final    = max(0, $base_score - $penalty + $bonus);
        if ($source_type === 'text_copy' && $final > 75) { $final = 75; }

        if ($critical_fail || $final < 50) {
            $decision = 'REJECTED';
        } elseif ($source_type === 'screenshot' && $final >= 80) {
            $decision = 'VALID';
        } else {
            $decision = 'SUSPICIOUS';
        }

        $parsed['txn_type'] = $this->_resolveTxnType($parsed, $operator);

        return $this->_result($decision, $operator, $final, $source_type, $parsed, $checks, $flags);
    }

    // -------------------------------------------------------------------------
    // Checks
    // -------------------------------------------------------------------------

    private function _checkDate(array $p, $op)
    {
        $today = $this->cfg['today_date'];
        if ($op === 'MTN') {
            if (empty($p['datetime'])) return ['status'=>'fail','detail'=>'Datetime non extrait'];
            $d = substr($p['datetime'], 0, 10);
            if ($d === $today) return ['status'=>'pass','detail'=>"Date {$d} ✓"];
            $yesterday = date('Y-m-d', strtotime($today . ' -1 day'));
            if ($d === $yesterday) return ['status'=>'warn','detail'=>"Date SMS ({$d}) est J-1 — transaction acceptée (J-1 toléré)"];
            return ['status'=>'fail','detail'=>"Date SMS ({$d}) ≠ aujourd'hui ({$today})"];
        }
        if (empty($p['txn_id'])) return ['status'=>'fail','detail'=>'txn_id absent'];
        if (!preg_match('/^[A-Z]{2}(\d{2})(\d{2})(\d{2})\./i', $p['txn_id'], $m))
            return ['status'=>'fail','detail'=>'Format txn_id invalide pour extraire la date'];
        $decoded = '20'.$m[1].'-'.$m[2].'-'.$m[3];
        if ($decoded === $today) {
            return ['status'=>'pass','detail'=>"Date txn_id {$decoded} ✓"];
        }
        $yesterday = date('Y-m-d', strtotime($today . ' -1 day'));
        if ($decoded === $yesterday) {
            return ['status'=>'warn','detail'=>"Date txn_id ({$decoded}) est J-1 — transaction acceptée (J-1 toléré)"];
        }
        return ['status'=>'fail','detail'=>"Date txn_id ({$decoded}) ≠ aujourd'hui ({$today})"];
    }

    private function _checkIdentity(array $p, $op)
    {
        $owner = strtoupper(trim($this->cfg['account_owner_name']));
        if ($op === 'MTN') {
            $mtn = $this->cfg['account_phone_mtn'];
            if (!empty($mtn) && !empty($p['sender_phone']) && $p['sender_phone'] === $mtn)
                return ['status'=>'warn','detail'=>'Expéditeur identique au compte propriétaire (auto-virement)'];
            return ['status'=>'pass','detail'=>'MTN : identité implicite'];
        }
        $rname  = strtoupper(trim($p['receiver_name'] ?? ''));
        $rphone = trim($p['receiver_phone'] ?? '');
        $phone  = trim($this->cfg['account_phone_orange']);
        $name_ok  = !empty($owner) && !empty($rname) && $this->_nameMatch($owner, $rname);
        $phone_ok = !empty($phone) && $rphone === $phone;
        if ($name_ok || $phone_ok)
            return ['status'=>'pass','detail'=>$name_ok ? "Destinataire \"{$rname}\" ✓" : "Téléphone {$rphone} ✓"];
        return ['status'=>'fail','detail'=>"Destinataire \"{$rname}\" ({$rphone}) ≠ compte ({$owner}/{$phone})"];
    }

    private function _checkTxnIdFormat(array $p, $op)
    {
        $id = $p['txn_id'] ?? '';
        if ($op === 'MTN') {
            return preg_match('/^\d{11}$/', $id)
                ? ['status'=>'pass','detail'=>"{$id} (11 chiffres) ✓"]
                : ['status'=>'fail','detail'=>"\"{$id}\" n'est pas 11 chiffres"];
        }
        return preg_match('/^[A-Z]{2}\d{6}\.\d{4}\.[A-Z]\d+$/i', $id)
            ? ['status'=>'pass','detail'=>"{$id} ✓"]
            : ['status'=>'fail','detail'=>"\"{$id}\" ≠ [XX][YYMMDD].[HHMM].[X][N+] (ex: PP ou MP)"];
    }

    private function _checkTxnIdSequential(array $p, $op)
    {
        $id = $p['txn_id'] ?? '';
        if ($op === 'MTN') {
            $last = (int)$this->cfg['last_mtn_txn_id'];
            if ($last === 0) return ['status'=>'pass','detail'=>'Pas de TXN précédent'];
            $cur = (int)$id;
            return $cur > $last
                ? ['status'=>'pass','detail'=>"{$cur} > {$last} ✓"]
                : ['status'=>'fail','detail'=>"{$cur} ≤ dernier {$last} (possible rejeu)"];
        }
        $last = (string)$this->cfg['last_orange_txn_id'];
        if ($last === '') return ['status'=>'pass','detail'=>'Pas de TXN précédent'];
        if (strcasecmp($id, $last) === 0) return ['status'=>'fail','detail'=>"Doublon exact : {$id}"];
        return strcasecmp($id, $last) > 0
            ? ['status'=>'pass','detail'=>"{$id} > {$last} ✓"]
            : ['status'=>'fail','detail'=>"{$id} antérieur à {$last} (antidaté)"];
    }

    private function _checkMsgStructure(array $p)
    {
        $text = strtolower($p['raw_text'] ?? '');
        $op   = $p['operator'] ?? '';
        $type = $p['txn_type'] ?? '';
        if ($op === 'MTN') {
            $is_en = stripos($text, 'you have') !== false;
            if ($is_en) {
                $req = $type === 'credit'
                    ? ['you have received', 'financial transaction id']
                    : ['you have transferred', 'financial transaction id'];
            } else {
                $req = $type === 'credit'
                    ? ['vous avez re', 'financial transaction id', 'frais']
                    : ['vous avez effectue avec succes', 'transaction id'];
            }
        } elseif (stripos($text, 'paiement de') !== false && stripos($text, 'reussi par') !== false) {
            $req = ['paiement de', 'reussi par', 'id transaction', 'montant'];
        } else {
            $req = ['transfert de','vers','reussi','id transaction',
                    'montant transaction','frais','commission','montant net','nouveau solde'];
        }
        $missing = array_filter($req, fn($kw) => strpos($text, $kw) === false);
        return empty($missing)
            ? ['status'=>'pass','detail'=>'Tous les mots-clés présents']
            : ['status'=>'fail','detail'=>'Absents : ' . implode(', ', $missing)];
    }

    private function _checkPhoneFormat(array $p, $op)
    {
        if ($op === 'MTN') {
            $ph = $p['sender_phone'] ?? '';
            if (empty($ph)) return ['status'=>'n/a','detail'=>'Pas de téléphone expéditeur'];
            if (preg_match('/^237[67]\d{8}$/', $ph) || preg_match('/^[67]\d{7,8}$/', $ph)) {
                return ['status'=>'pass','detail'=>"{$ph} ✓"];
            }
            return ['status'=>'fail','detail'=>"{$ph} ≠ 237[67]XXXXXXXX ou [67]XXXXXXX(X)"];
        }
        $phones = array_filter([$p['sender_phone']??'', $p['receiver_phone']??'']);
        if (empty($phones)) return ['status'=>'n/a','detail'=>'Aucun téléphone'];
        $bad = array_filter($phones, fn($p) => !preg_match('/^6[5-9]\d{7}$/', $p));
        return empty($bad)
            ? ['status'=>'pass','detail'=>'Formats Orange 9 chiffres ✓']
            : ['status'=>'fail','detail'=>'Format invalide : ' . implode(', ', $bad)];
    }

    private function _checkNetAmount(array $p, $op)
    {
        if ($op !== 'ORANGE') return ['status'=>'n/a','detail'=>'Non applicable (MTN)'];
        if ($p['amount']===null || $p['fees']===null || $p['net_amount']===null)
            return ['status'=>'n/a','detail'=>'Champs insuffisants'];
        $expected = $p['amount'] + $p['fees'];
        return abs($p['net_amount'] - $expected) <= 1.0
            ? ['status'=>'pass','detail'=>"net {$p['net_amount']} = {$p['amount']} + {$p['fees']} ✓"]
            : ['status'=>'fail','detail'=>"net {$p['net_amount']} ≠ {$p['amount']} + {$p['fees']} (attendu {$expected})"];
    }

    private function _checkAmountSanity(array $p)
    {
        $a = $p['amount'] ?? null;
        if ($a === null || $a <= 0) return ['status'=>'fail','detail'=>'Montant absent ou ≤ 0'];
        if ($a > 500000) return ['status'=>'warn','detail'=>"Montant élevé : {$a} XAF (> 500 000)"];
        return ['status'=>'pass','detail'=>"{$a} XAF ✓"];
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    private function _resolveTxnType(array $p, $op)
    {
        if ($op !== 'ORANGE') return $p['txn_type'] ?? 'unknown';
        $owner = strtoupper(trim($this->cfg['account_owner_name']));
        $phone = trim($this->cfg['account_phone_orange']);
        $rn = strtoupper(trim($p['receiver_name']??'')); $rp = trim($p['receiver_phone']??'');
        $sn = strtoupper(trim($p['sender_name']??''));   $sp = trim($p['sender_phone']??'');
        if ($this->_nameMatch($owner, $rn) || (!empty($phone) && $rp === $phone)) return 'credit';
        if ($this->_nameMatch($owner, $sn) || (!empty($phone) && $sp === $phone)) return 'debit';
        return 'unknown';
    }

    private function _nameMatch($needle, $haystack)
    {
        if (empty($needle) || empty($haystack)) return false;
        foreach (preg_split('/\s+/', $needle) as $w) {
            if (strpos($haystack, $w) === false) return false;
        }
        return true;
    }

    private function _result($decision, $op, $score, $src, array $p, array $checks, array $flags)
    {
        return [
            'decision'    => $decision,
            'authentic'   => ($decision === 'VALID'),
            'operator'    => $op,
            'final_score' => $score,
            'source_type' => $src,
            'txn_type'    => $p['txn_type'] ?? 'unknown',
            'extracted'   => [
                'txn_id'         => $p['txn_id']         ?? null,
                'amount'         => $p['amount']         ?? null,
                'fees'           => $p['fees']           ?? null,
                'commission'     => $p['commission']     ?? null,
                'net_amount'     => $p['net_amount']     ?? null,
                'sender_name'    => $p['sender_name']    ?? null,
                'sender_phone'   => $p['sender_phone']   ?? null,
                'receiver_name'  => $p['receiver_name']  ?? null,
                'receiver_phone' => $p['receiver_phone'] ?? null,
                'agent_name'     => $p['agent_name']     ?? null,
                'datetime'       => $p['datetime']       ?? null,
                'new_balance'    => $p['new_balance']    ?? null,
            ],
            'checks' => $checks,
            'flags'  => $flags,
        ];
    }
}
