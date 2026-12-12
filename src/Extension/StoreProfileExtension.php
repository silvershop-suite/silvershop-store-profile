<?php

declare(strict_types=1);

namespace SilverShop\StoreProfile\Extension;

use SilverShop\AddressFormats\AddressFormatRegistry;
use SilverShop\AddressFormats\AddressFormatter;
use SilverStripe\AssetAdmin\Forms\UploadField;
use SilverStripe\Assets\Image;
use SilverStripe\Core\Convert;
use SilverStripe\Core\Extension;
use SilverStripe\ORM\FieldType\DBHTMLText;
use SilverStripe\Forms\DropdownField;
use SilverStripe\Forms\EmailField;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\HeaderField;
use SilverStripe\Forms\TextField;
use SilverStripe\i18n\i18n;

/**
 * Applied to {@link \SilverStripe\SiteConfig\SiteConfig}. Holds the shop's central identity (name, legal name, VAT,
 * registration number, contact details, logo) and a single structured store address, shared by other modules (invoicing
 * seller, shipping labels sender, …). Address labels/formatting come from {@link \SilverShop\AddressFormats}.
 *
 * The legal name is the name of the business as registered (an invoice needs it); the shop name is the public (trade) name.
 * The registration number is the number at the chamber of commerce, with its name per country (`registration_labels`).
 * The company details (legal form, registered office, register court, managing directors, share capital, bank account) are what
 * company law asks on business documents in some countries; silvershop-suite/invoicing prints those that are filled in.
 *
 * @property \SilverStripe\SiteConfig\SiteConfig $owner
 * @property string $ShopName
 * @property string $LegalName
 * @property string $VatNumber
 * @property string $TaxNumber
 * @property string $ContactEmail
 * @property string $ContactPhone
 * @property string $StoreStreet
 * @property string $StoreAddressLine2
 * @property string $StorePostcode
 * @property string $StoreCity
 * @property string $StoreRegion
 * @property string $StoreCountryCode
 * @property string $RegistrationNumber
 * @property string $LegalForm
 * @property string $RegisteredOffice
 * @property string $RegisterCourt
 * @property string $Directors
 * @property string $ShareCapital
 * @property string $BankAccount
 * @property int $LogoID
 * @method Image Logo()
 */
class StoreProfileExtension extends Extension
{
    private static array $db = [
        'ShopName' => 'Varchar(255)',
        'LegalName' => 'Varchar(255)',
        'VatNumber' => 'Varchar(50)',
        // The number at the tax office (Germany: Steuernummer), which invoices can print instead of a VAT number (since 1.3).
        'TaxNumber' => 'Varchar(50)',
        'ContactEmail' => 'Varchar(255)',
        'ContactPhone' => 'Varchar(50)',
        'StoreStreet' => 'Varchar(255)',
        'StoreAddressLine2' => 'Varchar(255)',
        'StorePostcode' => 'Varchar(20)',
        'StoreCity' => 'Varchar(255)',
        'StoreRegion' => 'Varchar(100)',
        'StoreCountryCode' => 'Varchar(2)',
        // The number at the chamber of commerce or the trade register (KVK, KBO/BCE, HRB, SIREN/SIRET, RCS).
        'RegistrationNumber' => 'Varchar(50)',
        // Company details for business documents, printed by silvershop-suite/invoicing when filled in (since 1.3).
        'LegalForm' => 'Varchar(100)',
        'RegisteredOffice' => 'Varchar(255)',
        'RegisterCourt' => 'Varchar(255)',
        'Directors' => 'Varchar(255)',
        'ShareCapital' => 'Varchar(64)',
        'BankAccount' => 'Varchar(100)',
    ];

    /**
     * The company details, in the order a document prints them.
     */
    private const COMPANY_DETAILS = ['LegalForm', 'RegisteredOffice', 'RegisterCourt', 'Directors', 'ShareCapital', 'BankAccount'];

    /**
     * The name of the registration number per country (ISO code). A country that is not here: "Registration number".
     */
    private static array $registration_labels = [
        'NL' => 'KVK',
        'BE' => 'KBO/BCE',
        'DE' => 'HRB',
        'FR' => 'SIREN/SIRET',
        'LU' => 'RCS',
        'AT' => 'FN',
    ];

    private static array $has_one = [
        'Logo' => Image::class,
    ];

    private static array $owns = [
        'Logo',
    ];

    public function updateCMSFields(FieldList $fields): void
    {
        $format = AddressFormatRegistry::singleton()->formatFor($this->getOwner()->StoreCountryCode);

        $identity = [
            HeaderField::create('StoreIdentityHeader', _t(self::class . '.Identity', 'Shop identity')),
            TextField::create('ShopName', _t(self::class . '.ShopName', 'Shop name'))
                ->setDescription(_t(self::class . '.ShopNameDesc', 'Public name. Defaults to the site title when blank.')),
            TextField::create('LegalName', _t(self::class . '.LegalName', 'Legal name'))
                ->setDescription(_t(
                    self::class . '.LegalNameDesc',
                    'As registered, e.g. "Example Trading B.V.". Printed first on invoices; the shop name follows as "trading as" '
                    . 'when it is different.'
                )),
            TextField::create('VatNumber', _t(self::class . '.VatNumber', 'VAT / tax number')),
            TextField::create('TaxNumber', _t(self::class . '.TaxNumber', 'Tax number'))
                ->setDescription(_t(
                    self::class . '.TaxNumberDesc',
                    'The number at the tax office (Germany: Steuernummer). Printed on invoices when filled in; in Germany it can take '
                    . 'the place of the VAT number.'
                )),
            TextField::create('RegistrationNumber', $this->StoreRegistrationLabel())
                ->setDescription(_t(
                    self::class . '.RegistrationNumberDesc',
                    'The number at the chamber of commerce or the trade register, printed on invoices.'
                )),
            EmailField::create('ContactEmail', _t(self::class . '.ContactEmail', 'Contact email')),
            TextField::create('ContactPhone', _t(self::class . '.ContactPhone', 'Contact phone')),
            $logo = UploadField::create('Logo', _t(self::class . '.Logo', 'Logo')),
        ];
        $logo->setFolderName('store-profile');
        $logo->getValidator()->setAllowedExtensions(['jpg', 'jpeg', 'png', 'gif', 'svg', 'webp']);

        $company = [
            HeaderField::create('StoreCompanyHeader', _t(self::class . '.CompanyHeader', 'Company details for invoices')),
            TextField::create('LegalForm', _t(self::class . '.LegalForm', 'Legal form'))
                ->setDescription(_t(
                    self::class . '.LegalFormDesc',
                    'E.g. BV, GmbH, SAS, SRL. Printed when the legal name doesn\'t already say it.'
                )),
            TextField::create('RegisteredOffice', _t(self::class . '.RegisteredOffice', 'Registered office'))
                ->setDescription(_t(
                    self::class . '.RegisteredOfficeDesc',
                    'The city of the registered office (seat), for countries that print it, such as Germany, Austria and Belgium.'
                )),
            TextField::create('RegisterCourt', _t(self::class . '.RegisterCourt', 'Register court'))
                ->setDescription(_t(
                    self::class . '.RegisterCourtDesc',
                    'Where the business is registered: e.g. Amtsgericht München (DE), Handelsgericht Wien (AT), the city of the RCS '
                    . '(FR), the court of the RPR (BE).'
                )),
            TextField::create('Directors', _t(self::class . '.Directors', 'Managing directors'))
                ->setDescription(_t(
                    self::class . '.DirectorsDesc',
                    'Their names, separated by commas. A German GmbH prints all of them.'
                )),
            TextField::create('ShareCapital', _t(self::class . '.ShareCapital', 'Share capital'))
                ->setDescription(_t(self::class . '.ShareCapitalDesc', 'With the currency, e.g. "10 000 €". A French company prints it.')),
            TextField::create('BankAccount', _t(self::class . '.BankAccount', 'Bank account'))
                ->setDescription(_t(
                    self::class . '.BankAccountDesc',
                    'IBAN, and BIC if needed. Belgium asks for it on every invoice.'
                )),
        ];

        $address = [
            HeaderField::create('StoreAddressHeader', _t(self::class . '.Address', 'Store / return address')),
            TextField::create('StoreStreet', $format->labelFor('Address', _t(self::class . '.Street', 'Street + number'))),
            TextField::create('StoreAddressLine2', _t(self::class . '.AddressLine2', 'Address line 2')),
            TextField::create('StorePostcode', $format->labelFor('PostalCode', _t(self::class . '.Postcode', 'Postcode'))),
            TextField::create('StoreCity', $format->labelFor('City', _t(self::class . '.City', 'City'))),
            TextField::create('StoreRegion', $format->labelFor('State', _t(self::class . '.Region', 'State / province'))),
            DropdownField::create('StoreCountryCode', _t(self::class . '.Country', 'Country'), $this->countryOptions())
                ->setEmptyString(_t(self::class . '.ChooseCountry', '(choose a country)')),
        ];

        // Hide the region field for countries that don't use one (e.g. NL/BE/DE/GB).
        if ($format->isHidden('State')) {
            unset($address[5]);
        }

        $tab = $fields->fieldByName('Root.Shop') ? 'Root.Shop.ShopTabs.StoreProfile' : 'Root.StoreProfile';
        $fields->addFieldsToTab($tab, array_merge($identity, $company, $address));
    }

    /**
     * The label of the registration number for the shop's country: "Registration number (KVK)". The short name alone with
     * `$short`.
     */
    public function StoreRegistrationLabel(bool $short = false): string
    {
        $labels = (array) $this->getOwner()->config()->get('registration_labels');
        $name = (string) ($labels[strtoupper((string) $this->getOwner()->StoreCountryCode)] ?? '');
        if ($short) {
            return $name;
        }

        return $name !== ''
            ? _t(self::class . '.RegistrationNumberOf', 'Registration number ({name})', ['name' => $name])
            : _t(self::class . '.RegistrationNumber', 'Registration number');
    }

    /**
     * The company details that are filled in, field name => value: LegalForm, RegisteredOffice, RegisterCourt, Directors,
     * ShareCapital, BankAccount. Which a document prints, and with which labels, is up to the document's module.
     *
     * @return array<string, string>
     */
    public function StoreCompanyDetails(): array
    {
        $details = [];
        foreach (self::COMPANY_DETAILS as $field) {
            $value = trim((string) $this->getOwner()->getField($field));
            if ($value !== '') {
                $details[$field] = $value;
            }
        }

        return $details;
    }

    /**
     * The legal name, falling back to the shop name and then the site title. For documents that need the legal name.
     */
    public function StoreLegalName(): string
    {
        return (string) ($this->getOwner()->LegalName
            ?: $this->getOwner()->ShopName
            ?: $this->getOwner()->Title);
    }

    /**
     * The shop name when it is not the legal name (to print as "trading as"), else empty.
     */
    public function StoreTradingName(): string
    {
        $legal = trim((string) $this->getOwner()->LegalName);
        $shop = trim((string) $this->getOwner()->ShopName);

        return $legal !== '' && $shop !== '' && mb_strtolower($legal) !== mb_strtolower($shop) ? $shop : '';
    }

    /**
     * Public shop name, falling back to the legal name and then the site title.
     */
    public function StoreProfileName(): string
    {
        return (string) ($this->getOwner()->ShopName
            ?: $this->getOwner()->LegalName
            ?: $this->getOwner()->Title);
    }

    /**
     * The brand block for the shared notification-email header: the shop logo as an absolute-URL <img> when a
     * Logo is set, otherwise the shop name in the standard brand span. Returned as HTML so an email template can
     * render it directly ($SiteConfig.ShopEmailBrand); where store-profile is not installed the email templates
     * fall back to their own plain shop-name / site-title brand.
     */
    public function ShopEmailBrand(): DBHTMLText
    {
        $html = DBHTMLText::create();
        $name = $this->StoreProfileName();
        $logo = $this->getOwner()->Logo();

        if ($logo && $logo->exists()) {
            $resized = $logo->ScaleWidth(220);
            $src = ($resized && $resized->exists()) ? $resized->getAbsoluteURL() : $logo->getAbsoluteURL();
            $html->setValue(sprintf(
                '<img class="silvershop-email__logo" src="%s" alt="%s" '
                . 'style="display:block;border:0;max-width:220px;height:auto;margin:0 0 14px;" />',
                Convert::raw2att((string) $src),
                Convert::raw2att($name)
            ));

            return $html;
        }

        $html->setValue(sprintf('<span class="silvershop-email__brand">%s</span>', Convert::raw2xml($name)));

        return $html;
    }

    public function hasStoreAddress(): bool
    {
        return trim((string) $this->getOwner()->StoreStreet) !== ''
            && trim((string) $this->getOwner()->StoreCity) !== '';
    }

    /**
     * Address data in the generic shape the formatter/consumers expect.
     *
     * @return array<string, string>
     */
    public function StoreAddressData(): array
    {
        $code = strtolower((string) $this->getOwner()->StoreCountryCode);
        $countries = i18n::getData()->getCountries();
        $countryName = $code !== '' ? (string) ($countries[$code] ?? strtoupper($code)) : '';

        return [
            'Name' => $this->StoreProfileName(),
            'Company' => (string) $this->getOwner()->LegalName,
            'Address' => (string) $this->getOwner()->StoreStreet,
            'AddressLine2' => (string) $this->getOwner()->StoreAddressLine2,
            'City' => (string) $this->getOwner()->StoreCity,
            'State' => (string) $this->getOwner()->StoreRegion,
            'PostalCode' => (string) $this->getOwner()->StorePostcode,
            'Country' => $countryName,
        ];
    }

    public function StoreFormattedAddress(bool $html = false): string
    {
        return AddressFormatter::singleton()->format(
            $this->StoreAddressData(),
            (string) $this->getOwner()->StoreCountryCode,
            $html
        );
    }

    /**
     * @return array<string, string>
     */
    private function countryOptions(): array
    {
        $countries = i18n::getData()->getCountries();
        $options = [];
        foreach ($countries as $code => $name) {
            $options[strtoupper((string) $code)] = (string) $name;
        }
        asort($options);

        return $options;
    }
}
