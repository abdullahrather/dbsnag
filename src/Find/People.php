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
        Wilhelm William Wojciech Wolfgang Xavier Yan Yannick Yasmin Yusuf Yuki Yves Yvonne Zeynep Zofia
        Achille Adele Agata Agostino Aldo Alessandra Alessia Alessio Alfredo Amalia Ambra Amedeo Angelina Angelo Annalisa Antonella Antonietta Arianna Armando Arnaldo Arturo Augusto Aurora Beppe Benedetta Benedetto Benito Biagio Bruna
        Calogero Camilla Carlo Carmelo Caterina Cesare Chantal Cinzia Claudio Concetta Corrado Costanza Costantino Cristian Cristiano Damiano Daniele Dario Davide Debora Delfina Donatella Donato Edoardo Elisa Emanuela Emanuele Enrico Enzo
        Ermanno Ettore Eugenia Eugenio Fabrizia Fabrizio Fausto Federica Filippo Fiorella Flavia Flavio Franca Franco Fulvio Gaetano Gaia Germana Giacomo Gianfranco Gianluca Gianluigi Gianni Gilberto Gino Gioele Gioia Giorgia Giovanna
        Girolamo Giuliana Giuliano Giulio Giuseppina Graziella Greco Guido Ilaria Imelda Ivo Lamberto Lazzaro Letizia Licia Livia Livio Loredana Lorella Luciana Luciano Ludovica Luigi Luigina Marcello Margherita Marisa Martino Massimiliano
        Massimo Matilde Maurizio Mauro Melania Michela Milena Mirco Mirko Morena Nicolò Nino Ornella Osvaldo Ottavio Paola Pasquale Patrizio Piera Piero Pietro Pina Raffaele Raffaella Raffaello Renata Renato Riccardo Rocco Rodolfo Romana
        Romeo Rosalia Rosario Rosina Rossana Sabatino Salvatore Salvi Sandro Serena Silvana Silvio Simonetta Stefani Stefania Susanna Telemaco Tiziana Tiziano Tommaso Tonino Torquato Tullio Ubaldo Ugo Umberto Valentino Valerio Virgilio
        Vito Vittoria Vittorio Viviana Adela Adolfo Agustín Alba Alfonso Alonso Álvaro Amparo Andrés Ángel Araceli Asunción Aurelio Blanca Borja Caridad Carlota César Concepción Consuelo Cristóbal Dolores Eduardo Elvira Emilio Encarnación
        Enrique Ernesto Esperanza Esteban Estefanía Eulalia Felipe Gonzalo Graciela Guadalupe Guillermo Gustavo Héctor Hernán Ignacio Inés Íñigo Isidro Jaime Jesús Joaquín Julio Leandro Leticia Lidia Lola Lourdes Luz Macarena Marcela
        Marcos Margarita Mariano Maribel Marisol Maximino Mercedes Montserrat Natividad Nieves Nuria Octavio Óscar Paloma Paz Pilar Pío Rafaela Ramón Raúl Remedios Reyes Rocío Rodrigo Salvador Santiago Socorro Soledad Susana Tomás Trinidad
        Vicente Vicenta Yolanda Afonso Bernardo Catarina Duarte Filipa Gonçalo Henrique Inês Joana Luís Madalena Mafalda Margarida Nuno Rui Tiago Vasco Adrien Agathe Alain Alexandre Aline Amélie Anaïs André Arnaud Aude Audrey Aurélien
        Aurore Bastien Benoît Bernadette Bertrand Brigitte Capucine Cédric Christelle Christiane Christophe Claude Clémence Clément Colette Corinne Cyril Danièle Delphine Denis Didier Édouard Éliane Élise Élodie Émile Émilie Étienne Eugène
        Fabien Fabrice Franck François Frédéric Geneviève Geoffroy Georges Gérard Gilbert Gilles Ginette Grégoire Guy Hélène Hervé Honoré Hugues Isaac Jeanne Jeannine Joël Josette Laetitia Laurence Léa Léon Loïc Luc Lucien Lucy Madeleine
        Margaux Margot Marcelle Marguerite Martine Maryse Maurice Mélanie Michèle Mireille Nathalie Noël Odette Olivie Pascale Patrice Paulette Pénélope Philippine Raymonde Rémi Rémy Renée Sébastien Solange Stéphane Stéphanie Suzanne
        Sylvain Théodore Théophile Thérèse Thibaut Thierry Timothée Tristan Valentine Valérie Véronique Victoire Virginie Yann Zoé Aleksandra Alicja Aniela Antoni Apolonia Artur Bartek Bartosz Blanka Cezary Dagmara Damian Dariusz Dorota
        Ernest Fryderyk Gustaw Hubert Ignacy Iwona Jacek Janina Jarosław Jędrzej Józef Julita Kacper Kaja Kajetan Kalina Kamil Kamila Karol Kinga Klara Konstanty Kornelia Krystian Krystyna Ksawery Leszek Liliana Maks Maksymilian Małgorzata
        Marcelina Marcin Mariusz Maurycy Mieszko Mikołaj Miłosz Nataniel Nela Nikodem Oliwia Oliwier Paweł Przemysław Radosław Rafał Rozalia Ryszard Sławomir Stanisław Sylwia Szymon Tadeusz Tola Tymon Tymoteusz Urszula Wiktor Wiktoria
        Witold Zbigniew Zuzanna Amber Angel Ashley Austin Bailey Beth Beverly Billy Blake Bradley Brandi Brent Brett Brittany Bryan Caitlin Calvin Cameron Candice Cassandra Cassidy Chad Chase Chelsea Cheryl Christy Cody Cole Colin Connie
        Connor Corey Courtney Crystal Curtis Dale Dalton Dana Darren Dawn Debbie Debra Derek Derrick Devin Diane Dominic Duane Dustin Dylan Edwin Eileen Erin Ethan Evan Frederick Gabrielle Gail Garrett Gavin Geoffrey Gina Glen Glenn Gordon
        Graham Grant Hailey Haley Hilary Holly Ian Jake Jamie Jared Jay Jeff Jenna Jenny Jesse Jill Jim Jo Joanne Jodie Joe Joel Jon Jordan Joyce Katelyn Katie Kathryn Kathy Kayla Keith Kerry Kimberly Kirsty Kristen Kristin Kristina
        Kristine Lauren Lawrence Leah Leanne Lee Leslie Lewis Lindsay Lindsey Logan Lori Lynn Mackenzie Madison Malcolm Mandy Marilyn Marissa Mathew Megan Meghan Melinda Micheal Miranda Misty Mitchell Molly Morgan Neil Nigel Paige Pam
        Phillip Randall Randy Rhonda Rhys Ricky Rob Robyn Ronnie Ross Roy Sally Sam Savannah Shane Shannon Shaun Shawn Shelby Sheila Sherry Spencer Stacey Stacy Stuart Summer Tammy Tara Taylor Terence Terri Terry Tiffany Todd Toby Tom Tony
        Tonya Tracey Tracy Travis Trevor Troy Tyler Vicki Victoria Wayne Wesley Whitney Yvette Zachary Zoe Aart Anouk Bas Berend Daan Femke Floor Floris Gerrit Gijs Hein Ilse Jaap Jasper Jelle Jeroen Joost Joris Kees Koen Lieke Lotte
        Maarten Marieke Marijn Mees Niels Noor Pepijn Roos Rutger Sander Sanne Siem Stijn Teun Thijs Tijn Tjeerd Wim Willem Wouter Aleida Annelies Annemarie Antje Bärbel Birthe Carl Conny Detlef Ditmar Eberhard Edeltraud Ernst Folkert
        Friedhelm Gerda Gertrud Gudrun Hanne Hartmut Hedwig Henning Hildegard Irmgard Irmtraut Jochem Jost Käthe Leopold Lothar Lutz Magda Marika Marlies Mechthild Meike Mirja Niko Otmar Reiner Reinhold Rosel Rosmarie Rupert Siegfried
        Sieglinde Siegmar Sigmund Sigurd Traute Traude Uta Valentin Veit Waldemar Walburga Wiebke Wilfried Willi Winfried';

    private const string LAST = 'Adams Ahmed Albrecht Alexander Allen Ali Alonso Alvarez Andersen Anderson Andersson Arnold Bailey Baker Barbieri Barnes Bauer Baumann Beck Becker Bennett Berg Berger Bergmann Bernard Bertrand Bianchi Böhm Bonnet Brandt Braun Brooks Brown Bruno Bryant
        Busch Butler Campbell Carter Castillo Castro Clark Coleman Collins Colombo Conti Cook Cooper Costa Cox Cruz David Davies Davis Diaz Dietrich Dubois Dupont Durand Edwards Engel Eriksson Esposito Evans Fernandes Fernandez Ferrari Ferreira Fischer Fisher
        Flores Fontana Foster Fournier Franke Friedrich Fuchs Garcia Garnier Gallo Giordano Girard Gomes Gomez Gonzales Gonzalez Graf Graham Gray Greco Griffin Groß Günther Gupta Gutierrez Haas Hahn Hall Hamilton Hansen Hansson Harris Harrison Hartmann Hassan Heinrich
        Henderson Hernandez Herrmann Hoffmann Hofmann Horn Howard Huber Hughes Hussain Huang Ivanov Jackson Jäger Jankowski Jansen Janssen Jensen Jimenez Johansson Johnson Jones Jung Kaiser Kaminski Karlsson Kaya Keller Kelly Khan Kim Klein Koch Köhler König
        Kowalczyk Kowalski Kraft Krämer Kraus Krause Krüger Kruse Kuhn Kühn Kumar Lambert Lang Lange Larsen Larsson Lee Lefebvre Lehmann Leroy Lewandowski Lewis Li Lindberg Lindqvist Lombardi Long Lopez Lorenz Ludwig Maier Marino Marques Martin Martinez Mayer Mazur
        Meier Mendoza Mercier Meyer Miller Mitchell Möller Moore Morales Moreau Moreno Moretti Morgan Morris Mueller Müller Murphy Murray Myers Navarro Nelson Neumann Nguyen Nielsen Nilsson Novak Nowak Oliveira Olsen Olsson Ortiz Otto Özdemir Parker Patel Pedersen
        Pereira Perez Perry Persson Peters Petersen Peterson Petit Petrov Pfeiffer Phillips Pohl Powell Price Ramirez Ramos Reed Reyes Reynolds Ribeiro Ricci Richard Richardson Richter Rivera Rizzo Robert Roberts Robinson Rodrigues Rodriguez Rogers Romano Romero
        Rossi Roth Roux Ruiz Russell Russo Sahin Sanchez Sanders Santos Sauer Schäfer Schmid Schmidt Schmitt Schmitz Schneider Scholz Schreiber Schröder Schubert Schulte Schulz Schulze Schumacher Schuster Schwarz Scott Seidel Sharma Silva Simmons Simon Singh Smith
        Sommer Sousa Stein Stewart Sullivan Svensson Taylor Thomas Thompson Torres Tran Turner Vargas Vasquez Vogel Vogt Wagner Walker Wallace Walter Wang Ward Watson Weber Weiß Werner Williams Wilson Winkler Winter Wolf Wojcik Wood Wright Wu Yang Yildiz Yilmaz
        Young Zhang Ziegler Zielinski Zimmermann
        Agostini Amato Barone Basile Battaglia Bellini Benedetti Benvenuti Bernardi Bianco Bruni Caputo Caruso Castelli Cattaneo Coppola Costantini Damico Deangelis Donati Fabbri Farina Fabri Ferrara Ferraro Ferri Fiore Gatti Gentile
        Giuliani Grassi Grasso Guerra Leone Longo Lombardo Longhi Mancini Marchetti Mariani Marini Martinelli Martini Marchesi Mazza Messina Milani Montanari Monti Morelli Neri Orlando Pagano Palmieri Palumbo Parisi Pellegrini Pellegrino
        Piras Poli Rinaldi Riva Rossetti Ruggiero Sala Santoro Sartori Serra Silvestri Sorrentino Testa Valentini Villa Vitale Vitali Zanetti Aguilar Alvarado Arias Benítez Blanco Bravo Cabrera Calvo Campos Cano Carrasco Cortés Crespo
        Delgado Díez Domínguez Durán Fuentes Gallardo Gallego Garrido Gil Giménez Guerrero Herrera Herrero Hidalgo Ibáñez Iglesias León Lozano Marín Márquez Medina Méndez Molina Montero Mora Moya Muñoz Nieto Núñez Ortega Parra Pascual Peña
        Prieto Rojas Rubio Sáez Santana Santiago Soto Suárez Vázquez Vega Velasco Vicente Vidal Almeida Alves Azevedo Baptista Barbosa Barros Cardoso Carneiro Carvalho Correia Cunha Dias Faria Figueiredo Fonseca Gaspar Gonçalves Henriques
        Leite Lourenço Macedo Machado Matos Mendes Monteiro Neves Nogueira Nunes Pinheiro Pinto Pires Reis Rocha Simões Tavares Teixeira Valente Vaz Vieira Barbier Benard Besnard Blanc Blanchard Boucher Boyer Brunet Carpentier Charpentier
        Chevalier Clément Collet Cordier Delaunay Denis Deschamps Fabre Faure Fleury Fontaine Gaillard Gauthier Gautier Gérard Gillet Giraud Guérin Guillaume Guillot Hamon Hervé Hoarau Huet Hubert Jacob Jacquet Joly Lacroix Laine Laurent
        Leblanc Lebrun Leclerc Lecomte Legrand Lejeune Lemaire Lemoine Lévy Lucas Mallet Marchand Marie Masson Mathieu Maury Ménard Michaud Michel Millet Morel Morin Morvan Muller Nicolas Noël Olivier Paris Pascal Payet Pelletier Perret
        Perrin Perrot Philippe Picard Poirier Pons Prévost Regnier Renard Renaud Rey Rivière Roche Rolland Rousseau Roussel Royer Thierry Tessier Vallée Vincent Weiss Baran Bąk Borkowski Chmielewski Czarnecki Czerwiński Dąbrowski Duda
        Dudek Gajewski Głowacki Górski Grabowski Jabłoński Jakubowski Jasiński Jaworski Kalinowski Kaczmarek Kołodziej Kozłowski Krajewski Krawczyk Król Kubiak Kucharski Kwiatkowski Lis Maciejewski Majewski Makowski Malinowski Marciniak
        Michalak Michalski Mróz Nowakowski Nowicki Olszewski Ostrowski Pawlak Pawłowski Pietrzak Piotrowski Przybylski Rutkowski Sadowski Sawicki Sikora Sikorski Sobczak Sokołowski Stępień Szewczyk Szczepański Szymański Tomaszewski Urban
        Urbański Walczak Wasilewski Wieczorek Wiśniewski Witkowski Woźniak Wróbel Wróblewski Wysocki Zając Zakrzewski Zalewski Zawadzki Ziółkowski Armstrong Atkins Atkinson Ball Barker Barrett Begum Bell Berry Bird Bishop Black Bradley
        Burke Burns Burton Byrne Carr Chambers Chapman Cole Connor Cooke Cunningham Dawson Day Dean Dixon Duncan Ellis Ferguson Field Fletcher Ford Fox Freeman Gibson Gilbert Gordon Grant Green Gregory Hart Harvey Hayes Hicks Hill Holland
        Holmes Hopkins Houghton Howe Hudson Hunt Hunter James Jenkins Johnston Jordan Kaur Kennedy King Knight Lane Lawrence Lawson Lloyd Lowe Marsh Marshall Mason Matthews McDonald Mills Moss Nicholson Nolan Norton Owen Owens Page Palmer
        Parsons Payne Pearson Poole Porter Potter Pritchard Read Reid Rhodes Riley Rose Ross Saunders Sharp Shaw Shepherd Simpson Spencer Stephens Stevens Stone Sutton Todd Townsend Tucker Walsh Warren Watts Weaver Webb Wells West Weston
        Wheeler White Wilkins Wilkinson Willis Woods Arndt Bachmann Barth Beier Bender Benz Beyer Binder Blum Bock Bosch Brinkmann Burkhardt Conrad Decker Dreyer Eberhardt Ebert Eckert Ernst Fink Förster Frank Franz Freitag Fritz Fröhlich
        Fuhrmann Gebhardt Geiger Gerlach Götz Grimm Günter Hauser Heck Hein Heine Heinz Heller Hennig Henning Herbst Hermann Heß Hesse Hinz Holz Hübner Jahn Jost Karl Kern Kessler Kirsch Kohl Kolb Konrad Krebs Kreuzer Kunz Kunze Lauer
        Lindemann Lindner Link Löffler Lutz Marx Maurer May Menzel Mertens Merz Moser Nagel Naumann Neubauer Noack Nolte Oswald Paul Peter Petzold Pieper Popp Preuß Rapp Rau Reich Reichert Reimann Reinhardt Reuter Rieger Ritter Röder
        Rudolph Runge Schade Schenk Schilling Schlüter Schmidtke Schott Schramm Schreiner Schuler Schütz Schütze Seifert Siebert Singer Stahl Steffens Steiner Stephan Stoll Straub Strauß Thiel Thiele Ulrich Unger Voigt Voß Wegener Weidner
        Weis Wendt Wenzel Wiese Wild Wilhelm Will Wirth Witt Witte Wolff Wulf Zander Zeller Zimmer Zink Bakker Boer Bos Brouwer Dekker Dijk Dijkstra Hoekstra Jacobs Janssens Kok Koster Kuipers Maes Meijer Mulder Peeters Postma Prins
        Schouten Smeets Smit Smits Timmermans Veenstra Verbeek Vermeulen Visser Vos Vries Willems Wit';

    /** One word of a name: Anna-Lena, O'Neill, McDonald */
    private const string WORD = "\p{Lu}[\p{L}\p{M}]*(?:['’-]\p{L}[\p{L}\p{M}]*)*";

    /** Belongs to the last name, in lower case: van der Berg */
    private const string LINK = '(?:von|vom|van|zu|zur|de|del|della|der|den|di|da|dos|du|la|le|ter|ten|af|bin|al|el)';

    /** Anna Berg GmbH and Berg, Weber & Sons are companies. */
    private const string COMPANY = '/(?<![\p{L}\p{N}])(?:GmbH|mbH|AG|KG|KGaA|OHG|UG|Inc|Ltd|LLC|LLP|PLC|Corp|Group|Holding|SARL|SAS|SA|SNC|S\.?p\.?A|S\.?r\.?l|S\.?L|S\.?A|B\.?V|N\.?V|e\. ?K|e\. ?V|sp\. ?z ?o\.? ?o|(?:and|&|und|et|y|e|i) (?:Sons|Söhne|Fils|Hijos|Figli|Synowie|Co|Partners?|Associates))(?![\p{L}\p{N}])/ui';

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

    public static function isCompany(string $value): bool
    {
        return preg_match(self::COMPANY, $value) === 1;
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
