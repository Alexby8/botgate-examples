<?php

declare(strict_types=1);

final readonly class BitrixLeads
{
    public function __construct(private string $url, private string $field)
    {
        $parsed = parse_url($url);
        if ($parsed === false || ($parsed['scheme'] ?? '') !== 'https'
            || !isset($parsed['host']) || (isset($parsed['user']) || isset($parsed['pass']))
            || isset($parsed['query']) || isset($parsed['fragment'])
            || !preg_match('~^/rest/api/[0-9]+/[A-Za-z0-9_\\-]+/?$~D', $parsed['path'] ?? '')
            || !preg_match('/^UF_CRM_[A-Z0-9_]+$/D', $field)) {
            throw new InvalidArgumentException('Check BITRIX_WEBHOOK_URL and BITRIX_REQUEST_FIELD');
        }
    }

    /**
     * @param array{id:string,name:string,subject:string,created:string,attempts:int} $lead
     * @return array{state:string, remote:?string, error:?string, delay:int}
     */
    public function create(array $lead): array
    {
        [$status, $body] = $this->call('crm.lead.add', ['fields'=>[
            'title'=>'Заявка из Telegram #'.$lead['id'], 'name'=>$lead['name'],
            'comments'=>htmlspecialchars($lead['subject'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), $this->field=>$lead['id'],
        ]]);
        $item = objectOrEmpty($body['result'] ?? null);
        $id = self::id($item['id'] ?? null);
        if ($status >= 200 && $status < 300 && $id !== null) {
            return ['state'=>'done','remote'=>$id,'error'=>null,'delay'=>0];
        }
        $error = objectOrEmpty($body['error'] ?? null)['code'] ?? null;
        if ($status === 429 || $error === 'QUERY_LIMIT_EXCEEDED') {
            return ['state'=>'retry','remote'=>null,'error'=>'bitrix_limit','delay'=>min(120, 10 * (2 ** $lead['attempts']))];
        }
        if (is_string($error) && $status >= 200 && $status < 500) {
            return ['state'=>'failed','remote'=>null,'error'=>'bitrix_refused','delay'=>0];
        }
        return ['state'=>'unknown','remote'=>null,'error'=>'bitrix_result_unknown','delay'=>0];
    }

    /** @return list<string> */
    public function find(string $id): array
    {
        [$status, $body] = $this->call('crm.lead.list', [
            'filter'=>[[$this->field,'=',$id]], 'select'=>['id',$this->field],
        ]);
        $list = objectOrEmpty($body['result'] ?? null)['items'] ?? null;
        if ($status < 200 || $status >= 300 || !is_array($list) || isset($body['error'])) {
            throw new RuntimeException('Cannot reconcile leads');
        }
        $result = [];
        foreach ($list as $lead) {
            $lead = objectOrEmpty($lead);
            $remoteId = self::id($lead['id'] ?? null);
            if ($remoteId !== null && ($lead[$this->field] ?? null) === $id) {
                $result[] = $remoteId;
            }
        }
        if (count($list) >= 50 && count($result) < 2) {
            throw new RuntimeException('Incomplete result for the exact request ID');
        }
        return $result;
    }

    private static function id(mixed $id): ?string
    {
        return ((is_int($id) && $id > 0) || (is_string($id) && ctype_digit($id) && (int) $id > 0)) ? (string) $id : null;
    }

    /**
     * @param array<string, mixed> $params
     * @return array{int,array<string,mixed>}
     */
    private function call(string $method, array $params): array
    {
        $c = curl_init(rtrim($this->url,'/').'/'.$method);
        if ($c === false) {
            throw new RuntimeException('Cannot initialize cURL');
        }
        curl_setopt_array($c, [
            CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT=>3, CURLOPT_TIMEOUT=>8,
            CURLOPT_HTTPHEADER=>['Content-Type: application/json','Accept: application/json'],
            CURLOPT_POSTFIELDS=>json_encode($params, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
        ]);
        $raw = curl_exec($c);
        $status = (int) curl_getinfo($c, CURLINFO_RESPONSE_CODE);
        return [$status, objectOrEmpty(is_string($raw) ? json_decode($raw, true) : null)];
    }
}

function remote(): BitrixLeads
{
    return new BitrixLeads(setting('BITRIX_WEBHOOK_URL'), setting('BITRIX_REQUEST_FIELD'));
}
