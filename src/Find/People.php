<?php

declare(strict_types=1);

namespace Dbsnag\Find;

/**
 * Recognises people's names. They follow no pattern, so this knows common ones and takes what stands beside a known
 * first name for the last name. A single value proves little; a column full of them does.
 */
final class People
{
    private const string FIRST = 'Aaron Abdul Abdullah Adam Adrian Agnieszka Ahmed Aisha Alan Albert Alberto Alejandro Aleksander Alessandro Alex Alexander Alexandra Alexis Alfred Ali Alice Alicia Alina Amanda Amelia Amina Amir Amy Ana Anastasia Andrea
        Andreas Andrew Andrzej Angela Angelika Anita Anja Anke Ann Anna Anne Annette Anthony Anton Antonia Antonio Antoine Arjun Arne Arthur Astrid Aurelie Axel Aylin Ayse Barbara Beatrice Beatriz Ben Benjamin Bernd Bernhard Bettina Bianca Birgit Björn Bogdan
        Bram Brandon Brenda Brian Bruno Camille Carina Carla Carlos Carmen Carol Caroline Carolina Carsten Catherine Cecilia Celine Charles Charlotte Chiara Chloe Christa Christian Christina Christine Christoph Christopher Clara Claire Claudia Claus Cornelia Craig
        Cristina Cynthia Dagmar Daniel Daniela Danielle David Deborah Denise Dennis Diana Diego Dieter Dirk Dmitri Dominik Dominique Donald Donna Doris Dorothy Douglas Edward Ekaterina Elena Eleonora Elias Elif Elisabeth Elizabeth Ella Elke Emil Emilia Emily Emma
        Emre Eric Erik Erika Erwin Esra Esther Eugen Eva Evelyn Ewa Fabian Fabio Fatima Fatma Federico Felix Ferdinand Fernando Finn Florence Florian Frances Francesca Francesco Francisco Francois Francoise Frank Franz Frederik Frieda Friedrich Fritz Gabriel
        Gabriele Gabriella Gary Georg George Gerald Gerard Gerd Gerhard Giorgio Giovanni Gisela Giulia Giuseppe Gloria Greta Gregory Grzegorz Guillaume Günter Günther Gustav Hanna Hannah Hans Harald Harold Harry Hasan Hassan Heather Heidi Heike Heiko Heinrich Heinz
        Helen Helena Helga Helmut Hendrik Henri Henrik Henry Herbert Hermann Holger Horst Hugo Ibrahim Ida Igor Ines Inga Inge Ingeborg Ingo Ingrid Irene Irina Isabel Isabella Isabelle Ivan Jack Jacob Jacqueline Jacques Jakob Jakub James Jamal Jan Jana Jane Janet
        Janine Jasmin Jason Javier Jean Jeffrey Jennifer Jens Jeremy Jerome Jerzy Jessica Joachim Joan Joanna Joao Jochen Johan Johann Johanna Johannes John Jonas Jonathan Jorge Jörg José Josef Joseph Joshua Juan Judith Julia Julian Juliane Julie Julien Julius
        Jürgen Justin Justyna Karen Karim Karin Karl Karolina Katarzyna Katharina Katherine Kathleen Kathrin Katja Katrin Kelly Kenneth Kerstin Kevin Khalid Kim Kirsten Klaus Konrad Krzysztof Kurt Kyle Lara Lars Laura Laurent Lea Lena Leon Leonie Leonard Leonardo
        Lina Linda Lisa Lorenzo Louis Louise Luca Lucas Lucia Lucie Ludwig Luis Luisa Lukas Lukasz Maciej Magdalena Maja Malgorzata Manfred Manuel Manuela Marc Marcel Marco Marcus Marek Margaret Margarete Maria Marianne Marie Marina Mario Marion Mark Markus
        Marlene Marta Martha Martin Martina Mary Maryam Mateo Mateusz Mathieu Mathilde Matteo Matthew Matthias Max Maximilian Mehmet Mehdi Melanie Melissa Mia Michael Michaela Michal Michel Michele Michelle Miguel Mikhail Mila Miriam Mohamed Mohammad Mohammed
        Monica Monika Monique Moritz Muhammad Murat Mustafa Nadia Nadine Nancy Natalia Natalie Natasha Nathan Nicholas Nico Nicola Nicolas Nicole Niklas Nils Nina Noah Noemi Nora Norbert Olaf Oleg Olga Oliver Olivia Olivier Omar Oskar Oscar Otto Pablo Pamela
        Paolo Pascal Patricia Patrick Patrizia Paul Paula Paulina Paulo Pavel Pedro Peggy Peter Petra Philip Philipp Philippe Pierre Pieter Piotr Priya Rachel Rafael Rainer Ralf Ralph Ramona Raphael Raquel Raymond Rebecca Regina Reinhard Renate René Ricardo
        Richard Rita Robert Roberta Roberto Robin Roger Roland Rolf Roman Ronald Rosa Rosemarie Roswitha Ruben Rüdiger Rudolf Russell Ruth Ryan Sabine Sabrina Salma Samantha Samira Samuel Sandra Sandy Sara Sarah Sascha Scott Sean Sebastian Selina Serge
        Sergei Sergio Sharon Shirley Sigrid Silke Silvia Simon Simona Simone Sofia Sofie Sonja Sophia Sophie Stefan Stefanie Stefano Steffen Stephan Stephanie Stephen Steven Susan Susanne Svenja Sven Svetlana Sylvia Sylvie Tamara Tanja Tatiana Teresa Thea
        Theo Theodor Theresa Thomas Thorsten Tim Timothy Tina Tobias Tomasz Torsten Udo Ulrich Ulrike Ursula Ute Uwe Valentina Valeria Vanessa Vera Verena Veronika Victor Viktor Vincent Vincenzo Virginia Vladimir Volker Waltraud Walter Wendy Werner
        Wilhelm William Wojciech Wolfgang Xavier Yan Yannick Yasmin Yusuf Yuki Yves Yvonne Zeynep Zofia';

    private const string LAST = 'Adams Ahmed Albrecht Alexander Allen Ali Alonso Alvarez Andersen Anderson Andersson Arnold Bailey Baker Barbieri Barnes Bauer Baumann Beck Becker Bennett Berg Berger Bergmann Bernard Bertrand Bianchi Böhm Bonnet Brandt Braun Brooks Brown Bruno Bryant
        Busch Butler Campbell Carter Castillo Castro Clark Coleman Collins Colombo Conti Cook Cooper Costa Cox Cruz David Davies Davis Diaz Dietrich Dubois Dupont Durand Edwards Engel Eriksson Esposito Evans Fernandes Fernandez Ferrari Ferreira Fischer Fisher
        Flores Fontana Foster Fournier Franke Friedrich Fuchs Garcia Garnier Gallo Giordano Girard Gomes Gomez Gonzales Gonzalez Graf Graham Gray Greco Griffin Groß Günther Gupta Gutierrez Haas Hahn Hall Hamilton Hansen Hansson Harris Harrison Hartmann Hassan Heinrich
        Henderson Hernandez Herrmann Hoffmann Hofmann Horn Howard Huber Hughes Hussain Huang Ivanov Jackson Jäger Jankowski Jansen Janssen Jensen Jimenez Johansson Johnson Jones Jung Kaiser Kaminski Karlsson Kaya Keller Kelly Khan Kim Klein Koch Köhler König
        Kowalczyk Kowalski Kraft Krämer Kraus Krause Krüger Kruse Kuhn Kühn Kumar Lambert Lang Lange Larsen Larsson Lee Lefebvre Lehmann Leroy Lewandowski Lewis Li Lindberg Lindqvist Lombardi Long Lopez Lorenz Ludwig Maier Marino Marques Martin Martinez Mayer Mazur
        Meier Mendoza Mercier Meyer Miller Mitchell Möller Moore Morales Moreau Moreno Moretti Morgan Morris Mueller Müller Murphy Murray Myers Navarro Nelson Neumann Nguyen Nielsen Nilsson Novak Nowak Oliveira Olsen Olsson Ortiz Otto Özdemir Parker Patel Pedersen
        Pereira Perez Perry Persson Peters Petersen Peterson Petit Petrov Pfeiffer Phillips Pohl Powell Price Ramirez Ramos Reed Reyes Reynolds Ribeiro Ricci Richard Richardson Richter Rivera Rizzo Robert Roberts Robinson Rodrigues Rodriguez Rogers Romano Romero
        Rossi Roth Roux Ruiz Russell Russo Sahin Sanchez Sanders Santos Sauer Schäfer Schmid Schmidt Schmitt Schmitz Schneider Scholz Schreiber Schröder Schubert Schulte Schulz Schulze Schumacher Schuster Schwarz Scott Seidel Sharma Silva Simmons Simon Singh Smith
        Sommer Sousa Stein Stewart Sullivan Svensson Taylor Thomas Thompson Torres Tran Turner Vargas Vasquez Vogel Vogt Wagner Walker Wallace Walter Wang Ward Watson Weber Weiß Werner Williams Wilson Winkler Winter Wolf Wojcik Wood Wright Wu Yang Yildiz Yilmaz
        Young Zhang Ziegler Zielinski Zimmermann';

    /** One word of a name: Anna-Lena, O'Neill, McDonald */
    private const string WORD = "\p{Lu}[\p{L}\p{M}]*(?:['’-]\p{L}[\p{L}\p{M}]*)*";

    /** Belongs to the last name, in lower case: van der Berg */
    private const string LINK = '(?:von|vom|van|zu|zur|de|del|della|der|den|di|da|dos|du|la|le|ter|ten|af|bin|al|el)';

    /** @var array<string, array<string, true>> */
    private static array $known = [];

    public static function isFirst(string $value): bool
    {
        // Of Anna-Lena the first part has to be known. Behind a gap, both: Anna Schmidt is no first name.
        if (preg_match('/^\s*('.self::WORD.')(?: ('.self::WORD.'))?\s*$/u', self::capital($value), $match) !== 1) {
            return false;
        }

        return self::knows(self::FIRST, explode('-', $match[1])[0]) && (! isset($match[2]) || self::knows(self::FIRST, $match[2]));
    }

    public static function isLast(string $value): bool
    {
        return preg_match('/^\s*(?:'.self::LINK.' ){0,2}('.self::WORD.')\s*$/ui', $value, $match) === 1
            && array_filter(explode('-', $match[1]), static fn (string $part): bool => self::knows(self::LAST, $part)) !== [];
    }

    /** Anna Berg, Dr. Anna M. van der Berg, or Berg, Anna */
    public static function isFull(string $value): bool
    {
        $value = trim((string) preg_replace('/^\s*(?:(?:Mr|Mrs|Ms|Miss|Herr|Frau|Dr|Prof|Mme|M|Sr|Sra|Dott|Ing)\b\.? ?)+/u', '', $value));
        if (preg_match('/^([^,]+), ?([^,]+)$/u', $value, $match) === 1) {
            return self::isFirst($match[2]) && preg_match('/^(?:'.self::LINK.' ){0,2}'.self::WORD.'$/ui', $match[1]) === 1;
        }
        $words = explode(' ', $value);

        return count($words) >= 2 && count($words) <= 6
            && preg_match('/^'.self::WORD.'(?: (?:'.self::WORD.'|\p{Lu}\.|'.self::LINK.'))* '.self::WORD.'$/u', self::capital($value)) === 1
            && (self::isFirst($words[0]) || self::isLast($words[count($words) - 1]));
    }

    /** @return list<Hit> a known first name with a last name behind it. A first name alone could be any word. */
    public static function in(string $text): array
    {
        if (! mb_check_encoding($text, 'UTF-8')) {
            return [];
        }
        $end = '(?![\p{L}\p{N}@_])';
        $last = '(?: \p{Lu}\.)?+ (?:'.self::LINK.' ){0,2}('.self::WORD.')'.$end;
        // Only looks ahead at the last name, so that after "Call Anna" the search goes on with Anna and not behind it.
        preg_match_all('/(?<![\p{L}\p{N}@.\/_-])('.self::WORD.')(?='.$last.')/u', $text, $matches, PREG_OFFSET_CAPTURE);
        $hits = [];
        $done = 0;
        foreach ($matches[1] as $i => [$first, $offset]) {
            if ($offset < $done || ! self::isFirst($first)) {
                continue;
            }
            [$second, $at] = $matches[2][$i];
            $done = $at + strlen($second);
            // Anna Lena Berg
            if (self::isFirst($second) && preg_match('/\G'.$last.'/u', $text, $third, 0, $done) === 1) {
                $done += strlen($third[0]);
            }
            $hits[] = new Hit(Kind::FullName, $offset, substr($text, $offset, $done - $offset));
        }

        return $hits;
    }

    /** Some databases keep names in capitals or in small letters only. */
    private static function capital(string $value): string
    {
        return $value === mb_strtolower($value) || $value === mb_strtoupper($value) ? mb_convert_case($value, MB_CASE_TITLE) : $value;
    }

    private static function knows(string $list, string $name): bool
    {
        self::$known[$list] ??= array_fill_keys(preg_split('/\s+/', Names::plain($list)) ?: [], true);

        return isset(self::$known[$list][Names::plain($name)]);
    }
}
