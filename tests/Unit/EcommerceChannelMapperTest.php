<?php

namespace Tests\Unit;

use App\Support\EcommerceChannelMapper;
use PHPUnit\Framework\TestCase;

class EcommerceChannelMapperTest extends TestCase
{
    public function test_it_remaps_legacy_channels_to_ecommerce_payment_methods(): void
    {
        $this->assertSame('Online Card', EcommerceChannelMapper::toDisplay('Card/POS'));
        $this->assertSame('Online Card', EcommerceChannelMapper::toDisplay('Card Acquiring'));
        $this->assertSame('Express Checkout', EcommerceChannelMapper::toDisplay('POS Terminal'));
        $this->assertSame('Coupons', EcommerceChannelMapper::toDisplay('Bank Transfer'));
        $this->assertSame('Coupons', EcommerceChannelMapper::toDisplay('Buy Now Pay Later'));
        $this->assertSame('Digital Wallet', EcommerceChannelMapper::toDisplay('ATM'));
        $this->assertSame('Recurring Billing', EcommerceChannelMapper::toDisplay('API/Direct Debit'));
        $this->assertSame('International Checkout', EcommerceChannelMapper::toDisplay('Cross-Border Wire'));
        $this->assertSame('Instant Pay API', EcommerceChannelMapper::toDisplay('Open Banking API'));
        $this->assertSame('Web Checkout', EcommerceChannelMapper::toDisplay('Web Checkout'));
        $this->assertSame('Mobile App', EcommerceChannelMapper::toDisplay('Mobile App'));
    }

    public function test_it_resolves_display_names_back_to_raw_warehouse_values(): void
    {
        $this->assertSame(['Online Card', 'Card/POS', 'Card Acquiring'], EcommerceChannelMapper::toRawCandidates('Online Card'));
        $this->assertSame(['Coupons', 'Bank Transfer', 'Buy Now Pay Later'], EcommerceChannelMapper::toRawCandidates('Coupons'));
        $this->assertSame(['Digital Wallet', 'ATM'], EcommerceChannelMapper::toRawCandidates('Digital Wallet'));
        $this->assertSame(['Express Checkout', 'POS Terminal'], EcommerceChannelMapper::toRawCandidates('Express Checkout'));
    }

    public function test_it_normalizes_text_without_corrupting_unrelated_words(): void
    {
        $this->assertSame(
            'Unauthorized Online Card Processing fee waivers without approval',
            EcommerceChannelMapper::normalizeText('Unauthorized POS MDR fee waivers without approval')
        );
        $this->assertSame(
            'Express Checkout switch timeout SLA breaches',
            EcommerceChannelMapper::normalizeText('POS terminal switch timeout SLA breaches')
        );
        $this->assertSame(
            'Deposit posting position verified for Digital Wallet and Coupons',
            EcommerceChannelMapper::normalizeText('Deposit posting position verified for ATM and Bank Transfer')
        );
    }

    public function test_it_normalizes_full_audit_rows(): void
    {
        $normalized = EcommerceChannelMapper::normalizeRow([
            'transaction_id' => 'TXN-004490',
            'channel' => 'ATM',
            'primary_channel' => 'Card/POS',
            'title' => 'POS terminal latency on Bank Transfer',
            'amount_usd' => 1194.61,
        ]);

        $this->assertSame('Digital Wallet', $normalized['channel']);
        $this->assertSame('Online Card', $normalized['primary_channel']);
        $this->assertSame('Express Checkout latency on Coupons', $normalized['title']);
        $this->assertSame(1194.61, $normalized['amount_usd']);
    }
}
