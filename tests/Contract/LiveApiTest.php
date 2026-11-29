<?php

declare(strict_types=1);

namespace Puntjes\Tests\Contract;

use PHPUnit\Framework\TestCase;
use Puntjes\Auth\AccessToken;
use Puntjes\Auth\InMemoryTokenStore;
use Puntjes\Auth\TokenProvider;
use Puntjes\Auth\TokenStore;
use Puntjes\Config;
use Puntjes\Exception\AuthenticationException;
use Puntjes\Exception\NotFoundException;
use Puntjes\Exception\ValidationException;
use Puntjes\Generated\Customers\Lookup\LookupRequestBuilderGetRequestConfiguration;
use Puntjes\Generated\Errors\ErrorCode;
use Puntjes\Generated\Models;
use Puntjes\Generated\Products\Batch\BatchPostRequestBody;
use Puntjes\Generated\Products\ProductsRequestBuilderGetRequestConfiguration;
use Puntjes\Generated\PuntjesClient;
use Puntjes\Http\HttpClient;
use Puntjes\Http\Psr18RequestAdapter;
use Puntjes\Http\Transport;
use Puntjes\Puntjes;
use Puntjes\Tests\Contract\Support\CheckedHttpClient;
use Puntjes\Tests\Contract\Support\Live;
use Puntjes\Tests\Contract\Support\RequiredFields;
use Puntjes\WalletPass;

/**
 * Calls every operation through the generated client, built the way a consumer builds it.
 */
final class LiveApiTest extends TestCase
{
    private const CLIENT = 'generated';

    /** @var array<string, int|string> */
    private static array $state = [];

    private static ?TokenStore $sharedStore = null;

    private static ?CheckedHttpClient $http = null;

    private static function client(?TokenStore $tokenStore = null, ?string $secret = null): PuntjesClient
    {
        $tokenStore ??= $secret === null ? (self::$sharedStore ??= new InMemoryTokenStore) : null;

        return self::clientOf((string) getenv('PUNTJES_CLIENT_ID'), $secret ?? (string) getenv('PUNTJES_CLIENT_SECRET'), $tokenStore);
    }

    private static function clientOf(string $clientId, string $clientSecret, ?TokenStore $tokenStore = null): PuntjesClient
    {
        return Puntjes::make($clientId, $clientSecret, self::appUrl(), $tokenStore, httpClient: self::http(), maxRetries: 0);
    }

    /** The client a partner's box builds: the partner's own token, never a client credentials grant. */
    private static function partnerClient(): PuntjesClient
    {
        $config = new Config('partner', 'partner-token', self::appUrl(), maxRetries: 0);
        $tokens = new class(Live::partnerToken()) implements TokenProvider
        {
            public function __construct(private readonly string $token) {}

            public function token(bool $forceRefresh = false): AccessToken
            {
                return new AccessToken($this->token, time() + 3600);
            }
        };

        return new PuntjesClient(new Psr18RequestAdapter(new Transport($config, new HttpClient(self::http()), $tokens), rtrim($config->apiUrl(''), '/')));
    }

    private static function appUrl(): string
    {
        return (string) preg_replace('#/api/v1$#', '', Live::baseUrl());
    }

    private static function http(): CheckedHttpClient
    {
        return self::$http ??= new CheckedHttpClient(RequiredFields::fromSpecFile(), (string) parse_url(Live::baseUrl(), PHP_URL_PATH));
    }

    /** @return array{0: string, 1: string} the id and the current secret of the client the partner collected */
    private static function madeClient(): array
    {
        return [(string) self::$state['made_client_id'], (string) self::$state['made_client_secret']];
    }

    public static function tearDownAfterClass(): void
    {
        foreach (['a', 'b', 'c'] as $suffix) {
            try {
                self::client()->products()->byExternalId(self::sku($suffix))->delete()->wait();
            } catch (\Throwable) {
                continue;
            }
        }
    }

    private static function sku(string $suffix): string
    {
        return Live::runId().'-'.$suffix;
    }

    private static function email(string $suffix): string
    {
        return Live::runId().'-'.$suffix.'@example.test';
    }

    private static function customer(): string
    {
        return (string) self::$state['customer'];
    }

    public function test_check_health(): void
    {
        self::assertNotNull(self::client()->health()->get()->wait());
        Live::hit(self::CLIENT, 'checkHealth');
    }

    public function test_show_me(): void
    {
        self::assertNotSame('', self::client()->me()->get()->wait()->getData()->getDisplayName());
        Live::hit(self::CLIENT, 'showMe');
    }

    public function test_a_token_the_api_cannot_read_is_regranted_once_and_the_call_succeeds(): void
    {
        $store = new class implements TokenStore
        {
            public int $puts = 0;

            public int $forgets = 0;

            private bool $seeded = false;

            private InMemoryTokenStore $inner;

            public function __construct()
            {
                $this->inner = new InMemoryTokenStore;
            }

            public function get(string $key): ?AccessToken
            {
                if (! $this->seeded) {
                    $this->seeded = true;

                    return new AccessToken('not-a-token', time() + 3600);
                }

                return $this->inner->get($key);
            }

            public function put(string $key, AccessToken $token, int $ttl): void
            {
                $this->puts++;
                $this->inner->put($key, $token, $ttl);
            }

            public function forget(string $key): void
            {
                $this->forgets++;
                $this->inner->forget($key);
            }
        };

        self::assertNotSame('', self::client($store)->me()->get()->wait()->getData()->getDisplayName());
        self::assertSame(1, $store->forgets, 'The bad token is dropped once.');
        self::assertSame(1, $store->puts, 'The transport grants exactly one new token.');
    }

    public function test_credentials_the_api_rejects_are_unauthenticated(): void
    {
        try {
            self::client(null, 'not-the-secret')->me()->get()->wait();
            self::fail('Expected an AuthenticationException.');
        } catch (AuthenticationException $e) {
            self::assertSame(401, $e->status());
        }
    }

    public function test_show_statistics(): void
    {
        self::assertNotNull(self::client()->statistics()->get()->wait()->getData());
        Live::hit(self::CLIENT, 'showStatistics');
    }

    public function test_list_campaigns_types_the_config_union(): void
    {
        $campaigns = self::client()->campaigns()->get()->wait()->getData()->getData();
        Live::hit(self::CLIENT, 'listCampaigns');

        $moments = array_values(array_filter($campaigns, fn (Models\CampaignListData $c) => $c->getFamily() === 'customer_moment'));
        self::assertNotEmpty($moments, 'The voucher fixture creates a customer-moment campaign');
        self::assertInstanceOf(Models\MomentCampaignConfigData::class, $moments[0]->getConfig()->getMomentCampaignConfigData());
    }

    public function test_create_product(): void
    {
        $body = new Models\CreateProductData;
        $body->setExternalId(self::sku('a'));
        $body->setName('Contract product A');
        $body->setPriceCents(250);
        $body->setCategory(Live::runId());

        self::assertSame(self::sku('a'), self::client()->products()->post($body)->wait()->getData()->getExternalId());
        Live::hit(self::CLIENT, 'createProduct');
    }

    public function test_a_validation_error_is_a_typed_error(): void
    {
        $body = new Models\CreateProductData;
        $body->setExternalId(self::sku('invalid'));
        $body->setName('');

        try {
            self::client()->products()->post($body)->wait();
            self::fail('No exception for a 422');
        } catch (ValidationException $e) {
            self::assertSame(422, $e->status());
            self::assertSame(ErrorCode::ValidationError, $e->errorCode());
        }
    }

    public function test_show_product(): void
    {
        self::assertSame('Contract product A', self::client()->products()->byExternalId(self::sku('a'))->get()->wait()->getData()->getName());
        Live::hit(self::CLIENT, 'showProduct');
    }

    public function test_update_product(): void
    {
        $body = new Models\UpdateProductData;
        $body->setName('Contract product A2');

        self::assertSame('Contract product A2', self::client()->products()->byExternalId(self::sku('a'))->patch($body)->wait()->getData()->getName());
        Live::hit(self::CLIENT, 'updateProduct');
    }

    public function test_upsert_product(): void
    {
        $body = new Models\UpsertProductData;
        $body->setName('Contract product B');
        $body->setCategory(Live::runId());

        self::assertSame(self::sku('b'), self::client()->products()->byExternalId(self::sku('b'))->put($body)->wait()->getData()->getExternalId());
        Live::hit(self::CLIENT, 'upsertProduct');
    }

    public function test_list_products(): void
    {
        $config = new ProductsRequestBuilderGetRequestConfiguration(queryParameters: ProductsRequestBuilderGetRequestConfiguration::createQueryParameters(category: Live::runId()));

        self::assertCount(2, self::client()->products()->get($config)->wait()->getData()->getData());
        Live::hit(self::CLIENT, 'listProducts');
    }

    public function test_bulk_upsert_products(): void
    {
        $item = new Models\CreateProductData;
        $item->setExternalId(self::sku('c'));
        $item->setName('Contract product C');
        $item->setCategory(Live::runId());
        $body = new BatchPostRequestBody;
        $body->setProducts([$item]);

        self::assertSame(1, self::client()->products()->batch()->post($body)->wait()->getData()->getSummary()->getTotal());
        Live::hit(self::CLIENT, 'bulkUpsertProducts');
    }

    public function test_create_reward_from_product(): void
    {
        $body = new Models\CreateRewardFromProductData;
        $body->setPointCost(1);
        $body->setIdempotencyKey(Live::runId().'-reward');

        self::$state['reward'] = self::client()->products()->byExternalId(self::sku('a'))->reward()->post($body)->wait()->getData()->getId();
        self::assertIsInt(self::$state['reward']);
        Live::hit(self::CLIENT, 'createRewardFromProduct');
    }

    public function test_list_rewards(): void
    {
        $ids = array_map(fn ($r) => $r->getId(), self::client()->rewards()->get()->wait()->getData());

        self::assertContains(self::$state['reward'], $ids);
        Live::hit(self::CLIENT, 'listRewards');
    }

    public function test_list_branches(): void
    {
        $branches = self::client()->branches()->get()->wait()->getData();

        self::assertIsArray($branches);
        self::assertContainsOnlyInstancesOf(Models\BranchReferenceData::class, $branches);
        Live::hit(self::CLIENT, 'listBranches');
    }

    public function test_register_customer(): void
    {
        $body = new Models\CreateCustomerData;
        $body->setEmail(self::email('a'));
        $body->setExternalId(self::sku('cust-a'));
        $body->setFirstName('Contract');
        $body->setPhone(null);

        self::$state['customer'] = self::client()->customers()->post($body)->wait()->getData()->getId();
        self::assertIsInt(self::$state['customer']);
        Live::hit(self::CLIENT, 'registerCustomer');
    }

    public function test_show_customer_reads_the_nullable_fields(): void
    {
        $customer = self::client()->customers()->byCustomer(self::customer())->get()->wait()->getData();

        self::assertSame(self::email('a'), $customer->getEmail());
        self::assertNull($customer->getPhone());
        self::assertNull($customer->getDeactivatedAt());
        Live::hit(self::CLIENT, 'showCustomer');
    }

    public function test_an_unknown_customer_is_a_typed_not_found(): void
    {
        try {
            self::client()->customers()->byCustomer('999999999')->get()->wait();
            self::fail('No exception for a 404');
        } catch (NotFoundException $e) {
            self::assertSame('CUSTOMER_NOT_FOUND', $e->code());
        }
    }

    public function test_lookup_customer(): void
    {
        $config = new LookupRequestBuilderGetRequestConfiguration(queryParameters: LookupRequestBuilderGetRequestConfiguration::createQueryParameters(external_id: self::sku('cust-a')));

        self::assertSame(self::$state['customer'], self::client()->customers()->lookup()->get($config)->wait()->getData()->getId());
        Live::hit(self::CLIENT, 'lookupCustomer');
    }

    public function test_update_customer_by_external_id(): void
    {
        $body = new Models\UpdateCustomerData;
        $body->setFirstName('Patched');

        self::assertSame('Patched', self::client()->customers()->byExternalId()->byExternalId(self::sku('cust-a'))->patch($body)->wait()->getData()->getFirstName());
        Live::hit(self::CLIENT, 'updateCustomerByExternalId');
    }

    public function test_replace_customer_by_external_id(): void
    {
        $body = new Models\UpdateCustomerData;
        $body->setEmail(self::email('a'));
        $body->setFirstName('Replaced');

        self::assertSame('Replaced', self::client()->customers()->byExternalId()->byExternalId(self::sku('cust-a'))->put($body)->wait()->getData()->getFirstName());
        Live::hit(self::CLIENT, 'replaceCustomerByExternalId');
    }

    public function test_link_customer_external_id(): void
    {
        $customer = new Models\CreateCustomerData;
        $customer->setEmail(self::email('b'));
        self::client()->customers()->post($customer)->wait();

        $body = new Models\LinkExternalIdData;
        $body->setIdentifier(self::email('b'));
        $body->setExternalId(self::sku('cust-b'));

        self::assertSame(self::sku('cust-b'), self::client()->customers()->linkExternalId()->post($body)->wait()->getData()->getExternalId());
        Live::hit(self::CLIENT, 'linkCustomerExternalId');
    }

    public function test_change_customer_external_id(): void
    {
        $customer = new Models\CreateCustomerData;
        $customer->setEmail(self::email('ext'));
        $customer->setExternalId(self::sku('cust-ext'));
        $id = (string) self::client()->customers()->post($customer)->wait()->getData()->getId();

        $body = new Models\ChangeExternalIdData;
        $body->setExternalId(self::sku('cust-ext2'));

        self::assertSame(self::sku('cust-ext2'), self::client()->customers()->byCustomer($id)->externalId()->put($body)->wait()->getData()->getExternalId());
        Live::hit(self::CLIENT, 'changeCustomerExternalId');
    }

    public function test_merge_customers(): void
    {
        $kept = new Models\CreateCustomerData;
        $kept->setEmail(self::email('kept'));
        $keptId = self::client()->customers()->post($kept)->wait()->getData()->getId();

        $closed = new Models\CreateCustomerData;
        $closed->setEmail(self::email('closed'));
        $closedId = self::client()->customers()->post($closed)->wait()->getData()->getId();

        $body = new Models\MergeCustomersApiData;
        $body->setSource($closedId);
        $body->setAddPoints(true);
        $body->setIdempotencyKey(self::sku('merge'));

        self::assertSame($keptId, self::client()->customers()->byCustomer((string) $keptId)->merge()->post($body)->wait()->getData()->getId());
        self::assertSame($keptId, self::client()->customers()->byCustomer((string) $closedId)->get()->wait()->getData()->getMergedIntoCustomerId());
        Live::hit(self::CLIENT, 'mergeCustomers');
    }

    public function test_submit_transaction(): void
    {
        $body = new Models\CreateTransactionData;
        $body->setIdentifier(self::email('a'));
        $body->setTotalAmount(1000);
        $body->setIdempotencyKey(Live::runId().'-tx');

        self::assertNotNull(self::client()->transactions()->post($body)->wait()->getData());
        Live::hit(self::CLIENT, 'submitTransaction');
    }

    public function test_list_customer_transactions(): void
    {
        self::assertCount(1, self::client()->customers()->byCustomer(self::customer())->transactions()->get()->wait()->getData()->getData());
        Live::hit(self::CLIENT, 'listCustomerTransactions');
    }

    public function test_adjust_wallet(): void
    {
        $body = new Models\AdjustWalletApiData;
        $body->setAmount(50);
        $body->setReason('contract');
        $body->setIdempotencyKey(Live::runId().'-adjust');

        self::assertNotNull(self::client()->customers()->byCustomer(self::customer())->wallet()->adjust()->post($body)->wait()->getData());
        Live::hit(self::CLIENT, 'adjustWallet');
    }

    public function test_show_wallet(): void
    {
        self::assertGreaterThanOrEqual(50, self::client()->customers()->byCustomer(self::customer())->wallet()->get()->wait()->getData()->getBalance());
        Live::hit(self::CLIENT, 'showWallet');
    }

    public function test_list_ledger_entries(): void
    {
        self::assertNotEmpty(self::client()->customers()->byCustomer(self::customer())->ledger()->get()->wait()->getData()->getData());
        Live::hit(self::CLIENT, 'listLedgerEntries');
    }

    public function test_redeem_reward(): void
    {
        $body = new Models\CreateRedemptionData;
        $body->setIdentifier(self::email('a'));
        $body->setRewardId((int) self::$state['reward']);
        $body->setIdempotencyKey(Live::runId().'-redeem');

        self::$state['redemption'] = self::client()->redemptions()->post($body)->wait()->getData()->getConfirmationCode();
        self::assertIsString(self::$state['redemption']);
        Live::hit(self::CLIENT, 'redeemReward');
    }

    public function test_list_customer_redemptions(): void
    {
        self::assertCount(1, self::client()->customers()->byCustomer(self::customer())->redemptions()->get()->wait()->getData()->getData());
        Live::hit(self::CLIENT, 'listCustomerRedemptions');
    }

    public function test_lookup_redemption(): void
    {
        self::assertNotNull(self::client()->redemptions()->byCode((string) self::$state['redemption'])->get()->wait()->getData());
        Live::hit(self::CLIENT, 'lookupRedemption');
    }

    public function test_verify_redemption(): void
    {
        self::assertNotNull(self::client()->redemptions()->byCode((string) self::$state['redemption'])->verify()->post()->wait()->getData());
        Live::hit(self::CLIENT, 'verifyRedemption');
    }

    public function test_list_customer_vouchers(): void
    {
        $vouchers = self::client()->customers()->byCustomer((string) Live::voucher()['customer'])->vouchers()->get()->wait()->getData();

        self::assertContains(Live::voucher()['code'], array_map(fn ($v) => $v->getVoucherCode(), $vouchers));
        Live::hit(self::CLIENT, 'listCustomerVouchers');
    }

    public function test_lookup_voucher_types_the_discount_union(): void
    {
        $voucher = self::client()->vouchers()->byCode(Live::voucher()['code'])->get()->wait()->getData();
        Live::hit(self::CLIENT, 'lookupVoucher');

        self::assertInstanceOf(Models\VoucherPercentageDiscountData::class, $voucher->getDiscount()->getVoucherPercentageDiscountData());
    }

    public function test_verify_voucher(): void
    {
        $body = new Models\VerifyCampaignVoucherData;
        $body->setIdempotencyKey(Live::runId().'-voucher');

        self::assertNotNull(self::client()->vouchers()->byCode(Live::voucher()['code'])->verify()->post($body)->wait()->getData());
        Live::hit(self::CLIENT, 'verifyVoucher');
    }

    public function test_download_wallet_pass(): void
    {
        self::assertStringStartsWith('PK', (string) WalletPass::apple(self::client(), self::customer()));
        Live::hit(self::CLIENT, 'downloadWalletPass');
    }

    public function test_send_loyalty_card_refusal_path(): void
    {
        $body = new Models\SendLoyaltyCardRequestData;
        $body->setChannel(new Models\SendLoyaltyCardRequestData_channel('email'));

        try {
            self::client()->customers()->byCustomer('999999999')->sendCard()->post($body)->wait();
            self::fail('No exception for a 404');
        } catch (NotFoundException $e) {
            self::assertSame('CUSTOMER_NOT_FOUND', $e->code());
        }

        Live::hit(self::CLIENT, 'sendLoyaltyCard');
    }

    public function test_send_loyalty_card_by_external_id_refusal_path(): void
    {
        $body = new Models\SendLoyaltyCardRequestData;

        try {
            self::client()->customers()->byExternalId()->byExternalId(self::sku('nobody'))->sendCard()->post($body)->wait();
            self::fail('No exception for a 404');
        } catch (NotFoundException $e) {
            self::assertSame('EXTERNAL_ID_NOT_FOUND', $e->code());
        }

        Live::hit(self::CLIENT, 'sendLoyaltyCardByExternalId');
    }

    public function test_add_loyalty_card(): void
    {
        Live::requireOperation('addLoyaltyCard');
        [$code] = Live::loyaltyCards();
        $body = new Models\AddLoyaltyCardData;
        $body->setCode($code);

        $customer = self::client()->customers()->byCustomer(self::customer())->loyaltyCards()->post($body)->wait()->getData();

        self::assertSame($code, $customer?->getLoyaltyCardCode());
        Live::hit(self::CLIENT, 'addLoyaltyCard');
    }

    public function test_add_loyalty_card_by_external_id_replaces_the_card_given_back(): void
    {
        Live::requireOperation('addLoyaltyCardByExternalId');
        [$givenBack, $code] = Live::loyaltyCards();
        $body = new Models\AddLoyaltyCardData;
        $body->setCode($code);
        $body->setReplaces($givenBack);

        $customer = self::client()->customers()->byExternalId()->byExternalId(self::sku('cust-a'))->loyaltyCards()->post($body)->wait()->getData();

        self::assertSame($code, $customer?->getLoyaltyCardCode());
        Live::hit(self::CLIENT, 'addLoyaltyCardByExternalId');
    }

    public function test_lookup_gift_card(): void
    {
        Live::requireOperation('lookupGiftCard');
        $body = new Models\LookupGiftCardApiData;
        $body->setCode(Live::giftCard());

        $giftCard = self::client()->giftCards()->lookup()->post($body)->wait()->getData();
        Live::hit(self::CLIENT, 'lookupGiftCard');

        self::assertSame(substr(Live::giftCard(), -4), $giftCard?->getCodeLast4());
        self::assertSame(5000, $giftCard?->getAmountLeftCents());
    }

    public function test_redeem_gift_card_once_for_one_key(): void
    {
        Live::requireOperation('redeemGiftCard');
        $body = new Models\RedeemGiftCardApiData;
        $body->setCode(Live::giftCard());
        $body->setAmountCents(1750);
        $body->setIdempotencyKey(Live::runId().'-gift-card');

        $first = self::client()->giftCards()->redeem()->post($body)->wait()->getData();
        $retry = self::client()->giftCards()->redeem()->post($body)->wait()->getData();
        Live::hit(self::CLIENT, 'redeemGiftCard');

        self::assertSame(3250, $first?->getAmountLeftCents());
        self::assertSame(3250, $retry?->getAmountLeftCents());
    }

    public function test_undo_gift_card_redeem_puts_the_amount_back(): void
    {
        Live::requireOperation('redeemGiftCard');
        Live::requireOperation('undoGiftCardRedeem');
        $redeem = new Models\RedeemGiftCardApiData;
        $redeem->setCode(Live::giftCard());
        $redeem->setAmountCents(500);
        $redeem->setIdempotencyKey(Live::runId().'-redeem-undo');
        $redeemed = self::client()->giftCards()->redeem()->post($redeem)->wait()->getData();
        $body = new Models\UndoGiftCardRedeemApiData;
        $body->setCode(Live::giftCard());
        $body->setIdempotencyKey($redeem->getIdempotencyKey());

        $undone = self::client()->giftCards()->redeem()->undo()->post($body)->wait()->getData();
        Live::hit(self::CLIENT, 'undoGiftCardRedeem');

        self::assertNotNull($redeemed);
        self::assertSame($redeemed->getAmountLeftCents() + 500, $undone?->getAmountLeftCents());
    }

    public function test_load_blank_gift_card_once_for_one_key(): void
    {
        Live::requireOperation('loadGiftCard');
        $body = self::loadBlankGiftCardBody(Live::blankGiftCards()[0], '-load');

        $first = self::client()->giftCards()->load()->post($body)->wait()->getData();
        $retry = self::client()->giftCards()->load()->post($body)->wait()->getData();
        Live::hit(self::CLIENT, 'loadGiftCard');

        self::assertSame(substr(Live::blankGiftCards()[0], -4), $first?->getCodeLast4());
        self::assertSame(2500, $first?->getAmountLeftCents());
        self::assertSame(2500, $retry?->getAmountLeftCents());
    }

    public function test_undo_gift_card_load_leaves_nothing_on_the_card(): void
    {
        Live::requireOperation('loadGiftCard');
        Live::requireOperation('undoGiftCardLoad');
        $load = self::loadBlankGiftCardBody(Live::blankGiftCards()[1], '-undo');
        self::client()->giftCards()->load()->post($load)->wait();
        $body = new Models\UndoGiftCardLoadApiData;
        $body->setCode(Live::blankGiftCards()[1]);
        $body->setIdempotencyKey($load->getIdempotencyKey());

        $undone = self::client()->giftCards()->load()->undo()->post($body)->wait()->getData();
        Live::hit(self::CLIENT, 'undoGiftCardLoad');

        self::assertSame(0, $undone?->getAmountLeftCents());
    }

    public function test_create_partner_api_client(): void
    {
        Live::requireOperation('createPartnerApiClient');
        $body = new Models\CreatePartnerApiClientData;
        $body->setConnection(Live::partnerConnection());
        $body->setLabel('Contract till');

        $made = self::partnerClient()->partner()->clients()->post($body)->wait()->getData();
        Live::hit(self::CLIENT, 'createPartnerApiClient');

        self::assertNotNull($made);
        self::assertSame(self::client()->me()->get()->wait()->getData()->getDisplayName(), $made->getVendor()?->getName());
        self::$state['made_client_id'] = (string) $made->getClientId();
        self::$state['made_client_secret'] = (string) $made->getClientSecret();

        self::assertNotSame('', self::clientOf(...self::madeClient())->me()->get()->wait()->getData()->getDisplayName());
    }

    public function test_rotate_client_secret(): void
    {
        Live::requireOperation('rotateClientSecret');
        [$clientId, $secret] = self::madeClient();
        $body = new Models\ClientSecretData;
        $body->setClientSecret($secret);

        $rotated = self::clientOf($clientId, $secret)->client()->secret()->post($body)->wait()->getData();
        Live::hit(self::CLIENT, 'rotateClientSecret');

        self::assertNotNull($rotated);
        self::assertSame($clientId, $rotated->getClientId());
        self::assertNotSame($secret, $rotated->getClientSecret());
        self::$state['made_client_secret'] = (string) $rotated->getClientSecret();
    }

    public function test_delete_client(): void
    {
        Live::requireOperation('deleteClient');
        [$clientId, $secret] = self::madeClient();
        $body = new Models\ClientSecretData;
        $body->setClientSecret($secret);

        self::clientOf($clientId, $secret)->client()->delete($body)->wait();
        Live::hit(self::CLIENT, 'deleteClient');

        try {
            self::clientOf($clientId, $secret, new InMemoryTokenStore)->me()->get()->wait();
            self::fail('A deleted client still got a token.');
        } catch (AuthenticationException $e) {
            self::assertSame(401, $e->status());
        }
    }

    public function test_delete_product(): void
    {
        $products = self::client()->products();
        $products->byExternalId(self::sku('a'))->delete()->wait();
        $products->byExternalId(self::sku('b'))->delete()->wait();
        $products->byExternalId(self::sku('c'))->delete()->wait();

        $config = new ProductsRequestBuilderGetRequestConfiguration(queryParameters: ProductsRequestBuilderGetRequestConfiguration::createQueryParameters(category: Live::runId()));
        self::assertCount(0, $products->get($config)->wait()->getData()->getData());
        Live::hit(self::CLIENT, 'deleteProduct');
    }

    public function test_every_answer_carries_its_required_fields(): void
    {
        self::assertSame([], CheckedHttpClient::gaps());
    }

    public function test_every_operation_was_called(): void
    {
        self::assertSame([], Live::missed(self::CLIENT));
    }

    private static function loadBlankGiftCardBody(string $code, string $suffix): Models\LoadGiftCardApiData
    {
        $body = new Models\LoadGiftCardApiData;
        $body->setCode($code);
        $body->setAmountCents(2500);
        $body->setIdempotencyKey(Live::runId().$suffix);

        return $body;
    }
}
