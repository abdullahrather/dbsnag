<?php

declare(strict_types=1);

namespace Dbsnag\Tests\Find;

use Dbsnag\Column;
use Dbsnag\Find\Kind;
use Dbsnag\Find\Names;
use Dbsnag\Table;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class NamesTest extends TestCase
{
    #[DataProvider('personal')]
    public function test_personal_columns_are_recognised(Kind $kind, string $column, string $table = 'things', string $type = 'varchar'): void
    {
        self::assertSame($kind, self::kind($column, $table, $type));
    }

    /** @return iterable<string, array{0: Kind, 1: string, 2?: string, 3?: string}> */
    public static function personal(): iterable
    {
        $names = [
            'email' => 'email e_mail E-Mail customer_email emailAddress customeremail billing_email_2 courriel adresse_email correo_electronico',
            'phone' => 'phone phone1 mobileNumber TelefonNr tel_privat téléphone_portable telefone',
            'first name' => 'first_name firstName FIRSTNAME vorname prénom imię customerfirstname birth_mname',
            'last name' => 'last_name surname Nachname apellidos nom_de_famille achternaam',
            'full name' => 'full_name customer_name CustomerName kundenname recipient_name card_holder_name account_holder txtKundenname topic_first_poster_name',
            'user name' => 'username user_name user_login nickname identifiant messenger_id Benutzername',
            'birthday' => 'birthday date_of_birth dob dtNascita geburtsdatum fecha_nacimiento',
            'street' => 'street address address_line_1 billing_address Straße rechnungsstrasse lieferadresse indirizzo',
            'postcode' => 'zip zip_code PLZ postal_code code_postal cp',
            'city' => 'city billing_city Ort ville birth_place luogo_nascita Geburtsort',
            'bank account' => 'iban account_number Kontonummer',
            'card number' => 'card_number creditCardNumber',
            'ID number' => 'ssn passport_no tax_id Steuernummer codice_fiscale CodFisc kv_nummer',
            'IP address' => 'ip ip_address last_login_ip REMOTE_ADDR',
            'password or key' => 'password password_hash user_hash pass user_pass remember_token api_key Passwort',
        ];
        foreach ($names as $kind => $columns) {
            foreach (explode(' ', $columns) as $column) {
                yield "$column is $kind" => [Kind::from($kind), $column];
            }
        }
        foreach (['customers', 'professeurs', 'wp_users', 'Kunden_alt', 'contacts_2024', 'clientes', 'tbl_employees'] as $table) {
            yield "the name in $table" => [Kind::FullName, 'name', $table];
        }
        yield 'birthday as a date' => [Kind::Birthday, 'birthday', 'things', 'date'];
        yield 'phone as a number' => [Kind::Phone, 'phone', 'things', 'bigint'];
        yield 'IP address as bytes' => [Kind::Ip, 'ip', 'things', 'varbinary'];
        yield 'postcode as a number' => [Kind::Postcode, 'zip', 'things', 'int'];
    }

    #[DataProvider('notPersonal')]
    public function test_other_columns_are_not(string $column, string $table = 'customers', string $type = 'varchar'): void
    {
        self::assertNull(self::kind($column, $table, $type));
    }

    /** @return iterable<string, array{0: string, 1?: string, 2?: string}> */
    public static function notPersonal(): iterable
    {
        $names = 'id email_verified_at email_type phone_type email_template mail_subject mail_driver has_phone address_id city_id mac_address web_address macaddress email_hash password_changed_at token_count
            product_name file_name filename hostname company_name role_name status title description country currency amount zipped order report import_path shipping_method tier boarding_pass pass_through';
        foreach (preg_split('/\s+/', $names) ?: [] as $column) {
            yield $column => [$column];
        }
        foreach (['products', 'user_roles', 'customer_groups', 'shops', 'countries'] as $table) {
            yield "the name in $table" => ['name', $table];
        }
        yield 'mobile as yes or no' => ['mobile', 'visits', 'tinyint'];
        yield 'login as a time' => ['last_login', 'users', 'datetime'];
        yield 'address as a number' => ['address', 'orders', 'int'];
    }

    private static function kind(string $column, string $table, string $type): ?Kind
    {
        return Names::kind(new Table($table, [], [], [], []), new Column($column, $type, null, true, false, ''));
    }
}
