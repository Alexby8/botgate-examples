<?php

declare(strict_types=1);

use Google\Client;
use Google\Service\Exception as GoogleError;
use Google\Service\Sheets;
use Google\Service\Sheets\ValueRange;

final readonly class LeadSheet
{
    public function __construct(private Sheets $sheets, private string $spreadsheetId)
    {
    }

    /**
     * @param array{id:string,name:string,subject:string,created:string,attempts:int} $lead
     * @return array{state:string, remote:?string, error:?string, delay:int}
     */
    public function create(array $lead): array
    {
        $body = new ValueRange(['values' => [[$lead['id'], $lead['created'], $lead['name'], $lead['subject']]]]);
        try {
            $result = $this->sheets->spreadsheets_values->append(
                $this->spreadsheetId, 'Leads!A:D', $body,
                ['valueInputOption' => 'RAW', 'insertDataOption' => 'INSERT_ROWS']
            );
        } catch (GoogleError $e) {
            $status = $e->getCode();
            if ($status === 429) {
                return ['state'=>'retry','remote'=>null,'error'=>'google_429','delay'=>min(120, 10 * (2 ** $lead['attempts']))];
            }
            return ['state'=>in_array($status, [400,401,403,404], true) ? 'failed' : 'unknown',
                'remote'=>null,'error'=>'google_'.$status,'delay'=>0];
        }
        $range = $result->getUpdates()?->getUpdatedRange();
        return is_string($range) && $range !== ''
            ? ['state'=>'done','remote'=>$range,'error'=>null,'delay'=>0]
            : ['state'=>'unknown','remote'=>null,'error'=>'missing_range','delay'=>0];
    }

    /** @return list<string> */
    public function find(string $id): array
    {
        $result = $this->sheets->spreadsheets_values->get($this->spreadsheetId, 'Leads!A2:A')->getValues();
        $matches = [];
        foreach (is_array($result) ? $result : [] as $index => $cells) {
            if (is_int($index) && is_array($cells) && ($cells[0] ?? null) === $id) {
                $matches[] = 'Leads!A'.($index + 2);
            }
        }
        return $matches;
    }
}

function remote(): LeadSheet
{
    require_once __DIR__.'/vendor/autoload.php';
    $client = new Client(['retry' => ['retries' => 0]]);
    $client->setAuthConfig(setting('GOOGLE_APPLICATION_CREDENTIALS'));
    $client->setScopes([Sheets::SPREADSHEETS]);
    $client->setHttpClient(new GuzzleHttp\Client(['connect_timeout'=>3,'timeout'=>8]));
    return new LeadSheet(new Sheets($client), setting('GOOGLE_SHEETS_ID'));
}
