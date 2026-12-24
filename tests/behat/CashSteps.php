<?php

declare(strict_types=1);

namespace Clubhuesli\Behat;

use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Clubhuesli\Dao\CashDao;
use Clubhuesli\Http\Request;
use RuntimeException;

/**
 * Steps of the team cash (sprint 5). Used by {@see FeatureContext}.
 */
trait CashSteps
{
    /** @var CashDao Team cash of the scenario. */
    private CashDao $cashDao;

    private function cashRequest(string $method, string $team, string $path = '', array $body = []): void
    {
        $this->response = $this->kernel->handle(Request::create($method, '/teams/' . $this->groupId($team) . '/cash' . $path, $body));
    }

    /** Reads the cash of a team with the current account, without replacing the last response. */
    private function cashView(string $team): array
    {
        $previous = $this->response;
        $this->cashRequest('GET', $team);
        $this->theRecordIsSaved();
        $data           = $this->responseData();
        $this->response = $previous;

        return $data;
    }

    private function cashAccount(string $team, string $name): array
    {
        foreach ($this->cashView($team)['accounts'] as $account) {
            if ($account['name'] === $name) {
                return $account;
            }
        }
        throw new RuntimeException("Kein Konto von «{$name}» sichtbar");
    }

    private static function assertAmount(string $expected, mixed $actual, string $what): void
    {
        if ($actual === null || abs((float) $expected - (float) $actual) > 0.001) {
            throw new RuntimeException(sprintf('%s: erwartet %s, erhalten %s', $what, $expected, var_export($actual, true)));
        }
    }

    #[Given('/^ich "([^"]*)" im Team "([^"]*)" die Rolle Kassenwart gebe$/')]
    public function iMakeTreasurer(string $name, string $team): void
    {
        $this->cashRequest('PUT', $team, '/treasurers/' . $this->idOf($name));
    }

    #[When('/^ich im Team "([^"]*)" die Strafe "([^"]*)" mit "([^"]*)" in den Katalog aufnehme$/')]
    public function iAddFineType(string $team, string $label, string $amount): void
    {
        $this->cashRequest('POST', $team, '/fine-types', ['label' => $label, 'amount' => $amount]);
    }

    #[When('/^ich im Team "([^"]*)" bei der Strafe "([^"]*)" (den Betrag|den Status) auf "([^"]*)" setze$/')]
    public function iChangeFineType(string $team, string $label, string $what, string $value): void
    {
        $id = array_column($this->cashView($team)['catalog'], 'id', 'label')[$label];
        $this->cashRequest('PUT', $team, '/fine-types/' . $id, [$what === 'den Betrag' ? 'amount' : 'status' => $value]);
    }

    #[When('/^ich im Team "([^"]*)" "([^"]*)" mit der Strafe "([^"]*)" bestrafe$/')]
    public function iFine(string $team, string $names, string $label): void
    {
        $types = array_column($this->cashView($team)['catalog'], 'id', 'label');
        $this->cashRequest('POST', $team, '/fines', [
            'personIds'  => array_map(fn (string $name): string => $this->idOf(trim($name)), explode(',', $names)),
            'fineTypeId' => $types[$label] ?? 'unbekannt',
        ]);
    }

    #[When('/^ich im Team "([^"]*)" "([^"]*)" frei mit "([^"]*)" für "([^"]*)" bestrafe$/')]
    public function iFineFreely(string $team, string $name, string $amount, string $reason): void
    {
        $this->cashRequest('POST', $team, '/fines', ['personIds' => [$this->idOf($name)], 'reason' => $reason, 'amount' => $amount]);
    }

    #[When('/^ich im Team "([^"]*)" von "([^"]*)" eine Zahlung über "([^"]*)" mit "(cash|twint|bank_transfer)" verbuche$/')]
    public function iBookPayment(string $team, string $name, string $amount, string $method): void
    {
        $this->cashRequest('POST', $team, '/payments', ['personId' => $this->idOf($name), 'amount' => $amount, 'method' => $method]);
    }

    #[When('/^ich im Team "([^"]*)" bei "([^"]*)" alles als bezahlt mit "([^"]*)" verbuche$/')]
    public function iBookAllPaid(string $team, string $name, string $method): void
    {
        $this->cashRequest('POST', $team, '/payments', ['personId' => $this->idOf($name), 'all' => true, 'method' => $method]);
    }

    #[When('/^ich im Team "([^"]*)" die Ausgabe "([^"]*)" über "([^"]*)" erfasse$/')]
    public function iBookExpense(string $team, string $purpose, string $amount): void
    {
        $this->cashRequest('POST', $team, '/expenses', ['purpose' => $purpose, 'amount' => $amount, 'method' => 'twint']);
    }

    #[When('/^ich im Team "([^"]*)" die Zahlungsinfos "([^"]*)" erfasse$/')]
    public function iSavePaymentInfo(string $team, string $info): void
    {
        $this->cashRequest('PUT', $team, '/settings', ['paymentInfo' => $info]);
    }

    #[When('/^ich die Teamkasse von "([^"]*)" öffne$/')]
    public function iOpenCash(string $team): void
    {
        $this->cashRequest('GET', $team);
    }

    #[Then('/^ist in der Teamkasse "([^"]*)" bei "([^"]*)" "([^"]*)" offen$/')]
    public function openAmountIs(string $team, string $name, string $amount): void
    {
        self::assertAmount($amount, $this->cashAccount($team, $name)['open'], "Offen bei {$name}");
    }

    #[Then('/^ist der Kassenstand der Teamkasse "([^"]*)" "([^"]*)"$/')]
    public function balanceIs(string $team, string $amount): void
    {
        self::assertAmount($amount, $this->cashView($team)['balance'] ?? null, 'Kassenstand');
    }

    #[Then('/^ist die Summe offen in der Teamkasse "([^"]*)" "([^"]*)"$/')]
    public function openTotalIs(string $team, string $amount): void
    {
        self::assertAmount($amount, $this->cashView($team)['openTotal'] ?? null, 'Summe offen');
    }

    #[Then('/^sehe ich in der Teamkasse "([^"]*)" die Konten "([^"]*)"$/')]
    public function visibleAccounts(string $team, string $names): void
    {
        $actual = array_column($this->cashView($team)['accounts'], 'name');
        $wanted = array_map('trim', explode(',', $names));
        sort($actual);
        sort($wanted);
        if ($actual !== $wanted) {
            throw new RuntimeException(sprintf('Erwartet «%s», erhalten «%s»', implode(', ', $wanted), implode(', ', $actual)));
        }
    }

    #[Then('/^(sehe ich|sehe ich nicht) in der Teamkasse "([^"]*)" die (Ausgabe|Strafe im Katalog|Zahlungsinfo) "([^"]*)"$/')]
    public function visibleInCash(string $mode, string $team, string $kind, string $value): void
    {
        $view   = $this->cashView($team);
        $values = match ($kind) {
            'Ausgabe'          => array_column($view['expenses'] ?? [], 'purpose'),
            'Strafe im Katalog' => array_column($view['catalog'] ?? [], 'label'),
            default            => [$view['paymentInfo']],
        };
        if (in_array($value, $values, true) !== ($mode === 'sehe ich')) {
            throw new RuntimeException("{$kind} «{$value}»: unerwartet (sichtbar: " . implode(', ', $values) . ')');
        }
    }

    #[When('/^ich die Person "([^"]*)" aus der Datenbank entferne$/')]
    public function iDeleteThePersonRecord(string $name): void
    {
        $this->response = $this->kernel->handle(Request::create('DELETE', '/persons/' . $this->idOf($name)));
    }

    #[When('/^ich die Teamkassen auflisten lasse$/')]
    public function iListMyCashes(): void
    {
        $this->response = $this->kernel->handle(Request::create('GET', '/me/cash'));
    }

    #[Then('/^enthält die Liste der Teamkassen "([^"]*)"$/')]
    public function cashListContains(string $team): void
    {
        if (!in_array($team, array_column($this->responseData()['teams'] ?? [], 'name'), true)) {
            throw new RuntimeException("«{$team}» fehlt in der Liste der Teamkassen");
        }
    }

    #[Then('/^ist eine Mail an "([^"]*)" zur Strafe in der Warteschlange$/')]
    public function fineMailQueued(string $address): void
    {
        foreach ($this->mailQueueDao->nextPackage(100) as $mail) {
            if ($mail['to'] === $address && str_starts_with($mail['subject'], 'Teamkasse ')) {
                return;
            }
        }
        throw new RuntimeException("Keine Mail zur Strafe an {$address}");
    }

    #[Then('/^wird der Zugriff verweigert$/')]
    public function accessIsDenied(): void
    {
        if ($this->response()->getStatus() !== 403) {
            throw new RuntimeException('Erwartet 403, erhalten ' . $this->response()->getStatus());
        }
    }

    #[Given('/^"([^"]*)" ist aus dem Team "([^"]*)" ausgetreten$/')]
    public function hasLeftTheTeam(string $name, string $team): void
    {
        $this->iRecordTheExit($name, $team, 'Aktuell', (new \DateTimeImmutable('yesterday'))->format('Y-m-d'));
        $this->theRecordIsSaved();
    }

    /** Finds the first entry of a kind by person or purpose and cancels it. */
    #[When('/^ich im Team "([^"]*)" die (Strafe|Zahlung) von "([^"]*)" mit dem Grund "([^"]*)" storniere$/')]
    public function iCancelEntry(string $team, string $kind, string $name, string $reason): void
    {
        $rows = $this->cashAccount($team, $name)[$kind === 'Strafe' ? 'fines' : 'payments'];
        $this->cashRequest('POST', $team, ($kind === 'Strafe' ? '/fines/' : '/payments/') . $rows[0]['id'] . '/cancel', ['reason' => $reason]);
    }

    #[When('/^ich im Team "([^"]*)" die Ausgabe "([^"]*)" mit dem Grund "([^"]*)" storniere$/')]
    public function iCancelExpense(string $team, string $purpose, string $reason): void
    {
        $id = array_column($this->cashView($team)['expenses'], 'id', 'purpose')[$purpose];
        $this->cashRequest('POST', $team, "/expenses/{$id}/cancel", ['reason' => $reason]);
    }

    #[When('/^ich im Team "([^"]*)" (alle|"[^"]*") an die offenen Beträge erinnere$/')]
    public function iRemind(string $team, string $who): void
    {
        $this->cashRequest('POST', $team, '/reminders', $who === 'alle' ? ['all' => true] : ['personIds' => [$this->idOf(trim($who, '"'))]]);
    }

    #[When('/^ich im Team "([^"]*)" den Stand mit Stichtag "([^"]*)", Kassenstand "([^"]*)" und den Beträgen "([^"]*)" übernehme$/')]
    public function iTakeOver(string $team, string $date, string $balance, string $amounts): void
    {
        $accounts = [];
        foreach (array_filter(explode(',', $amounts)) as $pair) {
            [$name, $amount] = explode('=', $pair);
            $accounts[]      = ['personId' => $this->idOf(trim($name)), 'amount' => trim($amount)];
        }
        $this->cashRequest('POST', $team, '/takeover', ['date' => $date, 'balance' => $balance, 'accounts' => $accounts]);
    }

    #[Then('/^ist in der Warteschlange eine Mail an "([^"]*)" mit dem Text "([^"]*)"$/')]
    public function mailWithText(string $address, string $text): void
    {
        foreach ($this->mailQueueDao->nextPackage(100) as $mail) {
            if ($mail['to'] === $address && str_contains($mail['subject'] . "\n" . $mail['body'], $text)) {
                return;
            }
        }
        throw new RuntimeException("Keine Mail an {$address} mit «{$text}»");
    }

    #[Then('/^ist die Warteschlange leer$/')]
    public function queueIsEmpty(): void
    {
        if ($this->mailQueueDao->nextPackage(1) !== []) {
            throw new RuntimeException('Es wurden Mails vorgemerkt');
        }
    }
}
