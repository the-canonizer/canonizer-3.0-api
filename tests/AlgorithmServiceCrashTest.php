<?php

namespace Tests;

use App\Facades\Services\CampServiceFacade;
use App\Models\EtherAddresses;
use App\Models\Nickname;
use App\Models\ShareAlgorithm;
use App\Models\User;
use App\Services\Api\v1\AlgorithmService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;

class AlgorithmServiceCrashTest extends TestCase
{
    use DatabaseTransactions;

    private const NICK = 987654321;

    private function seedShare(string $date, string $value): void
    {
        $row = new ShareAlgorithm();
        $row->nick_name_id = self::NICK;
        $row->as_of_date = $date;
        $row->share_value = $value;
        $row->save();
    }

    public function test_shares_returns_latest_share_value(): void
    {
        $this->seedShare('2025-01-10', '16');
        $this->seedShare('2025-02-10', '25');
        $result = (new AlgorithmService())->shares(self::NICK, 0, 0, strtotime('2025-03-15'));
        $this->assertEquals(25, $result);
    }

    public function test_shares_sqrt_returns_sqrt(): void
    {
        $this->seedShare('2025-02-10', '25');
        $result = (new AlgorithmService())->shares_sqrt(self::NICK, 0, 0, strtotime('2025-03-15'));
        $this->assertSame(number_format(sqrt(25), 2), $result);
    }

    public function test_shares_falls_back_to_latest_record(): void
    {
        $this->seedShare('2023-05-10', '9');
        // As-of year 2025 has no rows, so the fallback branch must be used.
        $result = (new AlgorithmService())->shares(self::NICK, 0, 0, strtotime('2025-03-15'));
        $this->assertEquals(9, $result);
    }

    private function seedEtherUser(): Nickname
    {
        $user = User::factory()->create(['status' => 1]);
        $nickname = Nickname::factory()->create(['user_id' => $user->id]);
        $ether = new EtherAddresses();
        $ether->user_id = $user->id;
        $ether->name = 'wallet';
        $ether->address = '0xabc';
        $ether->balance = '0';
        $ether->save();
        return $nickname;
    }

    public function test_ether_sums_balances_with_http_fake(): void
    {
        config(['services.ether.url' => 'https://eth.test/', 'services.ether.key' => 'k']);
        Http::fake(['eth.test/*' => Http::response(['result' => '0xDE0B6B3A7640000'])]);
        $nickname = $this->seedEtherUser();

        $result = (new AlgorithmService())->ether($nickname->id);

        $this->assertEquals(1.0, $result);
        Http::assertSent(fn (Request $r) => $r->url() === 'https://eth.test/k'
            && str_contains($r->body(), 'eth_getBalance')
            && str_contains($r->body(), '0xabc'));
    }

    public function test_ether_returns_zero_on_http_failure(): void
    {
        config(['services.ether.url' => 'https://eth.test/', 'services.ether.key' => 'k']);
        Http::fake(['eth.test/*' => Http::response('', 500)]);
        $nickname = $this->seedEtherUser();

        $this->assertEquals(0, (new AlgorithmService())->ether($nickname->id));
    }

    public static function campCountAlgorithms(): array
    {
        return array_map(fn ($m) => [$m], [
            'PhD', 'christian', 'secular', 'mormon', 'uu', 'atheist', 'transhumanist',
            'united_utah', 'republican', 'forward_party', 'democrat', 'utah_forward_party',
        ]);
    }

    #[DataProvider('campCountAlgorithms')]
    public function test_campcount_algorithms_do_not_crash(string $method): void
    {
        $result = (new AlgorithmService())->$method(self::NICK, 0, 0, time());
        $this->assertIsNumeric($result);
    }

    #[DataProvider('campCountAlgorithms')]
    public function test_campcount_algorithms_route_through_facade(string $method): void
    {
        CampServiceFacade::shouldReceive('campCount')->once()->andReturn(5);
        $this->assertEquals(5, (new AlgorithmService())->$method(self::NICK, 0, 0, time()));
    }
}
