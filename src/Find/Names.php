<?php

declare(strict_types=1);

namespace Dbsnag\Find;

use Dbsnag\Column;
use Dbsnag\Table;

/**
 * What a column probably holds, judged by its name and type alone. Knows English, German, French, Spanish, Italian,
 * Dutch, Polish and Portuguese.
 */
final class Names
{
    /** Written without gaps and accents, so that first_name, firstName and FIRSTNAME are all found */
    private const array WORDS = [
        Kind::Email->value => 'email mail emailaddress mailaddress emailadresse mailadresse adressemail courriel correo correoelectronico postaelettronica',
        Kind::Phone->value => 'phone phonenumber phoneno telephone telephonenumber tel telno telnr mobile mobilephone mobilenumber mobileno cellphone cellnumber fax faxnumber faxnr whatsapp
            telefon telefonnummer telefonnr handy handynummer handynr mobil mobilnummer mobiltelefon faxnummer rufnummer festnetz telefoon telefoonnummer telefono movil cellulare telefone celular komorka telemovel telefonemovel',
        Kind::FirstName->value => 'firstname fname givenname forename middlename mname vorname rufname prenom primernombre voornaam imie primeironome',
        Kind::LastName->value => 'lastname lname surname familyname maidenname nachname familienname zuname geburtsname nomfamille nomdefamille apellido apellidos cognome achternaam nazwisko sobrenome apelido',
        Kind::FullName->value => 'fullname realname displayname accountholder cardholder contactperson accountowner kontoinhaber karteninhaber ansprechpartner kontaktperson nomcomplet nombrecompleto nomecompleto volledigenaam',
        Kind::Username->value => 'username userlogin login loginname nickname nick screenname nicename usernicename benutzername anmeldename spitzname pseudo nomutilisateur nombreusuario nomeutente gebruikersnaam utilizador identifiant messengerid messenger skype skypeid skypename telegram twitter twitterhandle instagram',
        Kind::Birthday->value => 'birthday birthdate dateofbirth dob birth bornon birthyear yearofbirth geburtstag geburtsdatum gebdatum geburtsjahr datenaissance datedenaissance fechanacimiento fechadenacimiento
            datanascita datadinascita geboortedatum dataurodzenia datanascimento datadenascimento nascita naissance nacimiento nascimento geboren geb',
        Kind::Street->value => 'street streetaddress streetname address addressline addr postaladdress strasse str strassenname anschrift adresse hausnummer hausnr housenumber rue direccion calle indirizzo adres straat straatnaam huisnummer ulica
            endereco rua morada',
        Kind::Postcode->value => 'zip zipcode postcode postalcode codpostal plz postleitzahl codepostal codigopostal codicepostale kodpocztowy cep cp',
        Kind::City->value => 'city town cityname ort wohnort geburtsort stadt ville ciudad citta stad woonplaats plaats miasto cidade localidade',
        Kind::Iban->value => 'iban bankaccount bankaccountnumber accountnumber accountno kontonummer kontonr bankkonto bankverbindung numerocuenta numeroconto rekeningnummer numerkonta',
        Kind::Card->value => 'cardnumber cardno creditcard creditcardnumber ccnumber kreditkarte kreditkartennummer kartennummer cartebancaire numerotarjeta tarjetacredito cartacredito',
        Kind::IdNumber->value => 'ssn socialsecurity socialsecuritynumber nationalid nationalidnumber passport passportid identificationid identitynumber passportnumber passportno taxid taxnumber driverlicense driverslicense driverlicensenumber driverslicensenumber
            nationalinsurancenumber nino steuernummer steuernr steuerid steueridnr sozialversicherungsnummer svnummer svnr ausweisnummer ausweisnr personalausweis personalausweisnummer reisepass reisepassnummer krankenversicherungsnummer
            numerosecuritesociale dni nie nif cifnif codicefiscale bsn pesel cpf curp codfisc codicefisc kvnummer kvnr krankenversichertennummer versichertennummer insurancenumber insuranceno healthinsurancenumber medicalrecordnumber',
        Kind::Ip->value => 'ip ipaddress ipaddr remoteaddr remoteip clientip userip ipadresse adresseip direccionip ipadres',
        Kind::Secret->value => 'password passwordhash passwd pwd userpass dbpass smtppass adminpass loginpass passphrase secret secretkey securekey clientsecret token apikey apitoken accesstoken refreshtoken privatekey cvv cvc otp totpsecret twofactorsecret recoverycodes
            twofactorrecoverycodes passwort passworthash kennwort motdepasse mdp contrasena wachtwoord haslo senha userhash pwdhash',
    ];

    /** With one of these beside it, a column tells something about the data and isn't the data itself: phone_type, email_verified_at */
    private const string ABOUT = 'is has can at id ids type kind status state count total verified confirmed sent sending enabled disabled allowed required visible optin optout consent format label prefix template subject body content
        text driver host hostname server port provider domain web website site url uri link mac wallet expires expiry expiration expired changed updated created length limit attempts policy category group language locale typ anzahl
        bestaetigt aktiv gesendet';

    /** People, and what belongs to one of them. Beside "name" they make it somebody's name. */
    private const string PEOPLE = 'person persons people user users customer customers client clients contact contacts member members employee employees staff patient patients student students teacher teachers doctor doctors guest guests address
        visitor visitors buyer buyers seller sellers subscriber subscribers applicant applicants candidate candidates participant participants attendee attendees passenger passengers driver drivers tenant tenants owner owners author authors
        recipient recipients sender receiver holder parent parents child children guardian guardians donor donors volunteer volunteers lead leads player players billing shipping addresses addressbook profile profiles
        kunde kunden benutzer nutzer mitarbeiter mitglied mitglieder kontakt kontakte personen patienten schueler lehrer gast gaeste empfaenger absender besteller bewerber teilnehmer mieter inhaber autor ansprechpartner adressen
        personne personnes utilisateur utilisateurs employe employes membre membres patiente eleve eleves cliente clientes usuario usuarios empleado empleados persona personas miembro miembros paciente pacientes alumno alumnos
        clienti utente utenti dipendente dipendenti persone klant klanten gebruiker gebruikers medewerker medewerkers klient klienci uzytkownik uzytkownicy pracownik pracownicy osoba osoby funcionario funcionarios pessoa pessoas
        professor professors professeur professeurs profesor profesores professore professori enseignant enseignants maestro maestros insegnante insegnanti lecturer lecturers instructor instructors nurse nurses physician physicians arzt aerzte medecin
        medecins medico medicos medici lawyer lawyers agent agents worker workers trainer trainers coach coaches manager managers reviewer reviewers commenter poster voter winner winners speaker speakers artist artists resident residents
        assistant assistants parent parents responsable responsables spouse beneficiary beneficiaries';

    private const array NAME = ['name', 'names', 'nom', 'nombre', 'nome', 'naam', 'nazwa'];

    /** Said of a table that is kept beside the one in use: customers_old */
    private const array ASIDE = ['old', 'new', 'archive', 'archived', 'backup', 'bak', 'copy', 'tmp', 'temp', 'history', 'deleted', 'alt', 'archiv', 'data', 'table', 'tbl'];

    /** What a column holds for the computer, written in front of its name: txtName, dtBirth */
    private const array PREFIXES = ['txt', 'str', 'vc', 'dt', 'dte', 'fld', 'col', 'num', 'lng', 'int', 'sz', 'f'];

    private const array ACCENTS = [
        'ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss', 'à' => 'a', 'á' => 'a', 'â' => 'a', 'ã' => 'a', 'ą' => 'a', 'ç' => 'c', 'ć' => 'c', 'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e', 'ę' => 'e',
        'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i', 'ł' => 'l', 'ñ' => 'n', 'ń' => 'n', 'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ś' => 's', 'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ź' => 'z', 'ż' => 'z',
    ];

    /** Dates with one of these words in their name are no birthdays. */
    private const string EVENT = '/creat|updat|modif|chang|delet|expir|regist|enrol|renew|start|begin|finish|deliver|shipp|order|invoice|publish|releas|login|visit|valid|payment|paid|sent|booked|erstellt|geaendert|geloescht|beginn|liefer|rechnung
        |bestell|faellig|gueltig|anmeld|debut|commande|facture|livraison|echeance|paiement|creacion|factura|pedido|entrega|inicio|vencim|scadenza|fattura|ordine|consegna|inizio|pagament|besteld|factuur|utworz|zamowien|platnosc|criacao/x';

    private const array EVENT_WORDS = ['end', 'due', 'from', 'until', 'till', 'seen', 'last', 'next', 'ende', 'von', 'bis', 'fin', 'fine', 'fim', 'einde', 'alta', 'baja'];

    /** These hold what a computer or a trader made, whatever it looks like. */
    private const array TECHNICAL = ['sku', 'ean', 'gtin', 'upc', 'isbn', 'issn', 'uuid', 'guid', 'currency', 'timezone', 'locale', 'mimetype', 'version', 'color', 'colour', 'farbe'];

    /** Beside a word for birth they ask where and not when. */
    private const array PLACES = ['place', 'city', 'town', 'ort', 'lieu', 'ville', 'lugar', 'ciudad', 'luogo', 'citta', 'plaats', 'miejsce', 'local', 'cidade'];

    /** @var array<string, Kind>|null */
    private static ?array $kinds = null;

    public static function kind(Table $table, Column $column): ?Kind
    {
        $words = self::words($column->name);
        if (count($words) > 1 && in_array($words[0], self::PREFIXES, true)) {
            array_shift($words);
        }
        // Alone it is a password, but a boarding pass is none.
        // The lines of an address, one of a text elsewhere
        $kind = $words === ['pass'] ? Kind::Secret : ($words === ['line'] && self::ofPeople($table->name) ? Kind::Street : null) ?? self::named($words) ?? (self::isName($words) && self::ofPeople($table->name) ? Kind::FullName : null);

        return $kind !== null && self::fits($kind, $column) ? $kind : null;
    }

    /** Whether a date says when something happened to the data or an order, and not when somebody was born */
    public static function isEvent(Column $column): bool
    {
        $words = self::words($column->name);

        return preg_match(self::EVENT, implode('', $words)) === 1 || array_intersect($words, self::EVENT_WORDS) !== [];
    }

    public static function isTechnical(Column $column): bool
    {
        $words = self::words($column->name);

        return $words !== [] && in_array($words[count($words) - 1], self::TECHNICAL, true);
    }

    /** @param list<string> $words */
    private static function named(array $words): ?Kind
    {
        $kind = self::byWords($words);

        return $kind === Kind::Birthday && array_intersect($words, self::PLACES) !== [] ? Kind::City : $kind;
    }

    /** @param list<string> $words */
    private static function byWords(array $words): ?Kind
    {
        // The last word says what a thing is: login_ip is an address. Of two that end there, the longer one knows more.
        for ($end = count($words); $end > 0; $end--) {
            for ($start = 0; $start < $end; $start++) {
                $kind = self::exact(implode('', array_slice($words, $start, $end - $start)));
                if ($kind !== null) {
                    return self::isAbout([...array_slice($words, 0, $start), ...array_slice($words, $end)], $kind) ? null : $kind;
                }
            }
            $kind = self::ending($words[$end - 1]);
            if ($kind !== null) {
                return self::isAbout([...array_slice($words, 0, $end - 1), ...array_slice($words, $end)], $kind) ? null : $kind;
            }
        }

        return null;
    }

    private static function exact(string $word): ?Kind
    {
        if (isset(self::kinds()[$word])) {
            return self::kinds()[$word];
        }
        foreach (self::NAME as $name) {
            if (str_ends_with($word, $name) && self::has(self::PEOPLE, substr($word, 0, -strlen($name)))) {
                return Kind::FullName;
            }
        }

        return null;
    }

    /** Words written together, as in rechnungsstrasse or customeremail. Short ones would be found by accident. */
    private static function ending(string $word): ?Kind
    {
        for ($i = 1; $i <= strlen($word) - 5; $i++) {
            $end = substr($word, $i);
            if (isset(self::kinds()[$end]) && (strlen($end) >= 7 || $end === 'email')) {
                return self::has(self::ABOUT, substr($word, 0, $i)) ? null : self::kinds()[$end];
            }
        }

        return null;
    }

    /** @param list<string> $others */
    private static function isAbout(array $others, Kind $kind): bool
    {
        foreach ($others as $word) {
            if (self::has(self::ABOUT, $word) || ($kind !== Kind::Secret && in_array($word, ['hash', 'md5', 'sha'], true))) {
                return true;
            }
        }

        return false;
    }

    /** @param list<string> $words */
    private static function isName(array $words): bool
    {
        return count($words) === 1 && in_array($words[0], self::NAME, true);
    }

    /** customers, wp_users and kunden_alt, but not user_roles: the last word says what the rows are. */
    private static function ofPeople(string $table): bool
    {
        $words = array_values(array_diff(self::words($table), self::ASIDE));

        return $words !== [] && self::has(self::PEOPLE, $words[count($words) - 1]);
    }

    private static function fits(Kind $kind, Column $column): bool
    {
        return $column->isText() || in_array($column->type, match ($kind) {
            Kind::Birthday => ['date', 'datetime', 'timestamp', 'year', 'int', 'bigint'],
            Kind::Phone, Kind::Iban, Kind::Card, Kind::IdNumber => ['bigint', 'decimal'],
            Kind::Postcode => ['smallint', 'mediumint', 'int', 'bigint', 'decimal'],
            Kind::Ip => ['int', 'bigint', 'binary', 'varbinary', 'inet4', 'inet6'],
            Kind::Secret => ['binary', 'varbinary', 'tinyblob', 'blob', 'json'],
            default => [],
        }, true);
    }

    /** @return list<string> in lower case, without accents and numbers */
    private static function words(string $name): array
    {
        $name = (string) preg_replace(['/(?<=[\p{Ll}\d])(?=\p{Lu})/u', '/(?<=\p{Lu})(?=\p{Lu}\p{Ll})/u'], ' ', $name);

        return preg_split('/[^a-z]+/', self::plain($name), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }

    /** In lower case and without accents: Jürgen and JUERGEN become the same. */
    public static function plain(string $text): string
    {
        return strtr(mb_strtolower($text), self::ACCENTS);
    }

    private static function has(string $list, string $word): bool
    {
        return $word !== '' && preg_match('/(?<!\S)'.preg_quote($word, '/').'(?!\S)/', $list) === 1;
    }

    /** @return array<string, Kind> */
    private static function kinds(): array
    {
        if (self::$kinds === null) {
            self::$kinds = [];
            foreach (self::WORDS as $kind => $words) {
                foreach (preg_split('/\s+/', $words) ?: [] as $word) {
                    self::$kinds[$word] = Kind::from($kind);
                }
            }
        }

        return self::$kinds;
    }
}
