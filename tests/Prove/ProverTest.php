<?php

declare(strict_types=1);

namespace Dbsnag\Tests\Prove;

use Dbsnag\Database;
use Dbsnag\Find\Kind;
use Dbsnag\Prove\Prover;
use Dbsnag\Prove\Witness;
use Dbsnag\Schema;
use Dbsnag\Tests\DatabaseTestCase;

final class ProverTest extends DatabaseTestCase
{
    public function test_one_real_value_is_found_behind_many_mistaken_ones(): void
    {
        $witness = new Witness;
        $values = [];
        for ($i = 0; $i < 1500; $i++) {
            $witness->saw(Kind::Email, "person$i@firma.de", '');
            $values[] = "($i, 'person$i@firma.de')";
        }
        $copy = Database::target($this->create('CREATE TABLE log (id INT PRIMARY KEY, entry VARCHAR(90)); INSERT INTO log VALUES '.implode(', ', $values)));

        // Only the last one comes by again, as if the others had only been taken for known.
        $proof = (new Prover($copy, $witness))->prove(Schema::of($copy), static fn () => $witness->saw(Kind::Email, 'person1499@firma.de', ''));

        self::assertSame(['log.entry' => 1], $proof->left());
    }
}
