<?php
/**
 * IRIOS Media for PrestaShop
 *
 * @license GPL-2.0-or-later
 */

namespace IriosMedia\PrestaShop;

/**
 * IRIOS Media uids of a registered customer (Identity): customer id, email and the phone of their address in E.164
 * (the address's country, else the shop's). PrestaShop has no default billing address, so the address is the invoice
 * address of their latest order or, without orders, their first active address; it also gives the country, region and
 * postcode of the customer's traits (USU-2). Never a delivery address alone: it can be someone else's.
 */
class CustomerUids
{
    /** @return list<array{namespace: string, uid: string}> */
    public static function of(\Customer $customer): array
    {
        $address = self::address((int) $customer->id);

        return Identity::uids((int) $customer->id, (string) $customer->email, self::phone($address));
    }

    /** The customer's address for uids and traits, or null. */
    public static function address(int $idCustomer): ?\Address
    {
        if ($idCustomer <= 0) {
            return null;
        }
        $id = (int) \Db::getInstance()->getValue(
            'SELECT o.`id_address_invoice` FROM `' . _DB_PREFIX_ . 'orders` o'
            . ' WHERE o.`id_customer` = ' . (int) $idCustomer . ' ORDER BY o.`date_add` DESC, o.`id_order` DESC'
        );
        if ($id <= 0) {
            $id = (int) \Address::getFirstCustomerAddressId($idCustomer);
        }
        if ($id <= 0) {
            return null;
        }
        $address = new \Address($id);

        return \Validate::isLoadedObject($address) && (int) $address->id_customer === $idCustomer ? $address : null;
    }

    /** The address's phone (mobile first) in E.164, or null. */
    public static function phone(?\Address $address): ?string
    {
        if ($address === null) {
            return null;
        }
        $phone = trim((string) $address->phone_mobile) !== '' ? (string) $address->phone_mobile : (string) $address->phone;

        return Identity::e164($phone, self::country($address));
    }

    /** ISO code of the address's country, else of the shop's. */
    public static function country(?\Address $address): string
    {
        $iso = $address !== null && $address->id_country ? (string) \Country::getIsoById((int) $address->id_country) : '';

        return $iso !== '' ? $iso : (string) \Country::getIsoById((int) \Configuration::get('PS_COUNTRY_DEFAULT'));
    }

    /**
     * Country, region and postcode of an address, the only parts of it that leave the store (DAT-5).
     *
     * @return array{country: ?string, region: ?string, postcode: ?string}|null
     */
    public static function traits(?\Address $address): ?array
    {
        if ($address === null) {
            return null;
        }
        $region = '';
        if ($address->id_state) {
            $state = new \State((int) $address->id_state);
            $region = trim((string) $state->iso_code) !== '' ? (string) $state->iso_code : (string) $state->name;
        }
        $country = $address->id_country ? (string) \Country::getIsoById((int) $address->id_country) : '';

        return [
            'country' => $country !== '' ? $country : null,
            'region' => $region !== '' ? $region : null,
            'postcode' => trim((string) $address->postcode) !== '' ? trim((string) $address->postcode) : null,
        ];
    }
}
