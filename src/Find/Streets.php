<?php

declare(strict_types=1);

namespace Dbsnag\Find;

use Dbsnag\Problem;

/** Recognises a street with a house number. Without a number it could be the name of anything. */
final class Streets
{
    private const string NUMBER = '\d{1,4} ?(?:[a-zA-Z](?![\p{L}\p{N}]))?(?: ?[-\/] ?\d{1,4}[a-z]?)?';

    private const string WORD = "\p{Lu}[\p{L}'’.-]*";

    private const string LINK = "(?:de|del|della|des|du|da|do|dos|la|le|las|los|l'|von|van|der|den|dem)";

    private const string ENGLISH = '(?:Street|St|Road|Rd|Lane|Ln|Avenue|Ave|Drive|Dr|Way|Court|Ct|Boulevard|Blvd|Close|Place|Pl|Square|Sq|Terrace|Crescent|Gardens|Grove|Hill|Row|Manor|Mews|Park|Walk|View|Vale|Green|Gate|Parkway|Pkwy|Circle|Cir|Trail|Highway|Hwy|Path|Ridge|Loop|Quay|Wharf)';

    /** The ones that mean nothing else. "Python Drive 3" and "Chapter Court 2" are no streets. */
    private const string ENGLISH_ONLY = '(?:Street|St|Road|Rd|Lane|Ln|Avenue|Ave|Boulevard|Blvd|Terrace|Crescent)';

    /** Is the whole value one? A town behind it, as in "Mill Lane 4, Bristol", still counts. */
    public static function is(string $value): bool
    {
        $value = trim($value);
        $oneCase = mb_strtolower($value) === $value || mb_strtoupper($value) === $value;
        $hits = self::in($oneCase ? mb_convert_case($value, MB_CASE_TITLE) : $value);

        // Without capitals to go by, "sent via order 5" would hold an Italian street.
        return $hits !== [] && strlen($value) <= 120 && strlen($hits[0]->text) * 2 >= strlen($value) && (! $oneCase || $hits[0]->offset === 0);
    }

    /** @return list<Hit> */
    public static function in(string $text): array
    {
        if (! mb_check_encoding($text, 'UTF-8') || preg_match('/\d/', $text) !== 1) {
            return [];
        }
        $number = self::NUMBER;
        $word = self::WORD;
        $link = self::LINK;
        $english = self::ENGLISH;
        $only = self::ENGLISH_ONLY;
        $patterns = [
            // Lindenweg 12, Lange Str. 5a, Keizersgracht 100, Storgatan 3
            "(?:$word )?\p{Lu}[\p{L}.-]*(?:straße|strasse|str\.|weg|platz|allee|gasse|ring|damm|ufer|stieg|chaussee|straat|laan|plein|gracht|kade|singel|dijk|gatan|gata|vägen|gade|vej|veien) $number",
            "(?:{$word}[ -]){1,3}(?:Straße|Strasse|Str\.|Weg|Platz|Allee|Gasse|(?<=-)Ring|Damm|Ufer) $number",
            // 12 Mill Lane, 4b St. Mary's Road; and Mill Lane 12
            "\d{1,5}[a-zA-Z]?,? (?:$word ){1,3}$english(?![\p{L}\p{N}])\.?",
            "(?:$word ){1,3}$only $number",
            // Via Garibaldi 7, Calle de Alcalá, 20, ul. Długa 5
            "(?:Rue|Avenue|Boulevard|Chemin|Quai|Via|Viale|Piazza|Corso|Calle|Avenida|Plaza|Paseo|Rua|Praça|Travessa|[Uu]l\.|Ulica|[Aa]l\.) (?:$link ?){0,2}$word(?: (?:$link ){0,2}$word){0,3},? $number",
            // 12 bis, rue de la Paix
            "\d{1,4}(?: ?(?:bis|ter))?,? (?:[Rr]ue|[Aa]venue|[Bb]oulevard|[Cc]hemin|[Qq]uai|[Pp]lace|[Aa]llée|[Ii]mpasse) (?:$link ?){0,2}$word(?:[ -](?:$link ){0,2}$word){0,3}",
        ];
        if (preg_match_all('/(?<![\p{L}\p{N}])(?:'.implode('|', $patterns).')/u', $text, $matches, PREG_OFFSET_CAPTURE) === false) {
            throw new Problem('A text is too complicated to search for streets: '.preg_last_error_msg());
        }

        return array_map(static fn (array $match): Hit => new Hit(Kind::Street, $match[1], rtrim($match[0])), $matches[0]);
    }
}
