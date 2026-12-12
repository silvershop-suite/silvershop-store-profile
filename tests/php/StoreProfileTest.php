<?php

declare(strict_types=1);

namespace SilverShop\StoreProfile\Tests;

use SilverStripe\Dev\SapphireTest;
use SilverStripe\SiteConfig\SiteConfig;

class StoreProfileTest extends SapphireTest
{
    protected $usesDatabase = true;

    public function testNameFallsBackToTitle(): void
    {
        $config = SiteConfig::create(['Title' => 'My Shop']);
        $config->write();
        $this->assertSame('My Shop', $config->StoreProfileName());

        $config->ShopName = 'Silvershop';
        $this->assertSame('Silvershop', $config->StoreProfileName());
    }

    public function testFormattedAddressUsesCountryRules(): void
    {
        $config = SiteConfig::create([
            'Title' => 'My Shop',
            'ShopName' => 'Silvershop',
            'StoreStreet' => 'Voorbeeldstraat 1',
            'StorePostcode' => '1011 AB',
            'StoreCity' => 'Amsterdam',
            'StoreCountryCode' => 'NL',
        ]);
        $config->write();

        $this->assertTrue($config->hasStoreAddress());
        $formatted = $config->StoreFormattedAddress();
        $this->assertStringContainsString('Voorbeeldstraat 1', $formatted);
        $this->assertStringContainsString('1011 AB Amsterdam', $formatted);
        $this->assertStringContainsString('Netherlands', $formatted);
    }

    public function testNoAddressWhenEmpty(): void
    {
        $config = SiteConfig::create(['Title' => 'My Shop']);
        $config->write();
        $this->assertFalse($config->hasStoreAddress());
    }

    public function testEmailBrandFallsBackToNameSpanWithoutLogo(): void
    {
        $config = SiteConfig::create(['Title' => 'My Shop', 'ShopName' => 'Silvershop']);
        $config->write();

        $brand = (string) $config->ShopEmailBrand();
        $this->assertStringContainsString('silvershop-email__brand', $brand);
        $this->assertStringContainsString('Silvershop', $brand);
        $this->assertStringNotContainsString('<img', $brand);
    }

    /**
     * An invoice needs the legal name; the shop name is the trade name, printed next to it only when it is another name.
     */
    public function testLegalNameComesFirst(): void
    {
        $config = SiteConfig::create(['Title' => 'My Shop', 'ShopName' => 'Koffie & Co', 'LegalName' => 'Bonen Handel B.V.']);
        $config->write();

        $this->assertSame('Bonen Handel B.V.', $config->StoreLegalName());
        $this->assertSame('Koffie & Co', $config->StoreTradingName());
        // As before, for emails and labels.
        $this->assertSame('Koffie & Co', $config->StoreProfileName());

        $config->ShopName = 'bonen handel b.v.';
        $this->assertSame('', $config->StoreTradingName(), 'the same name is not printed twice');
        $config->LegalName = '';
        $config->ShopName = 'Koffie & Co';
        $this->assertSame('Koffie & Co', $config->StoreLegalName(), 'without a legal name: the shop name');
        $this->assertSame('', $config->StoreTradingName());
    }

    public function testRegistrationNumberHasTheNameOfItsCountry(): void
    {
        $config = SiteConfig::create(['Title' => 'My Shop', 'StoreCountryCode' => 'NL', 'RegistrationNumber' => '12345678']);
        $config->write();

        $this->assertSame('KVK', $config->StoreRegistrationLabel(true));
        $this->assertSame('Registration number (KVK)', $config->StoreRegistrationLabel());
        $this->assertSame('Registration number (KBO/BCE)', $config->update(['StoreCountryCode' => 'BE'])->StoreRegistrationLabel());
        $this->assertSame('HRB', $config->update(['StoreCountryCode' => 'DE'])->StoreRegistrationLabel(true));
        $this->assertSame('SIREN/SIRET', $config->update(['StoreCountryCode' => 'FR'])->StoreRegistrationLabel(true));
        $this->assertSame('RCS', $config->update(['StoreCountryCode' => 'LU'])->StoreRegistrationLabel(true));
        $this->assertSame('Registration number', $config->update(['StoreCountryCode' => 'US'])->StoreRegistrationLabel());

        $fields = $config->update(['StoreCountryCode' => 'NL'])->getCMSFields();
        $this->assertSame('Registration number (KVK)', $fields->dataFieldByName('RegistrationNumber')?->Title());
        $this->assertSame('Legal name', $fields->dataFieldByName('LegalName')?->Title());
    }

    /**
     * The details company law asks on business documents in some countries: only those that are filled in, in a fixed order.
     */
    public function testCompanyDetails(): void
    {
        $config = SiteConfig::create(['Title' => 'My Shop', 'StoreCountryCode' => 'DE']);
        $config->write();
        $this->assertSame([], $config->StoreCompanyDetails());

        $config->update([
            'BankAccount' => ' DE89 3704 0044 0532 0130 00 ',
            'LegalForm' => 'GmbH',
            'RegisterCourt' => 'Amtsgericht München',
            'Directors' => 'Erika Muster, Max Muster',
            'ShareCapital' => '',
        ]);
        $this->assertSame([
            'LegalForm' => 'GmbH',
            'RegisterCourt' => 'Amtsgericht München',
            'Directors' => 'Erika Muster, Max Muster',
            'BankAccount' => 'DE89 3704 0044 0532 0130 00',
        ], $config->StoreCompanyDetails());

        $fields = $config->getCMSFields();
        foreach (['TaxNumber', 'LegalForm', 'RegisteredOffice', 'RegisterCourt', 'Directors', 'ShareCapital', 'BankAccount'] as $name) {
            $this->assertNotNull($fields->dataFieldByName($name), $name . ' is in the CMS');
        }
        $this->assertSame('Register court', $fields->dataFieldByName('RegisterCourt')->Title());
    }

    public function testEmailBrandEscapesName(): void
    {
        $config = SiteConfig::create(['ShopName' => 'Tom & Jerry']);
        $config->write();

        $this->assertStringContainsString('Tom &amp; Jerry', (string) $config->ShopEmailBrand());
    }
}
