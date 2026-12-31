<?php

declare(strict_types=1);

namespace Dbsnag\Tests\Choose;

use Dbsnag\Choose\Links;
use Dbsnag\Database;
use Dbsnag\Schema;
use Dbsnag\Tests\DatabaseTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class LinksTest extends DatabaseTestCase
{
    /** @return iterable<string, array{string, array<string, string>}> */
    public static function databases(): iterable
    {
        yield 'the usual name' => ['CREATE TABLE customers (id INT PRIMARY KEY); CREATE TABLE orders (id INT PRIMARY KEY, customer_id INT, billing_customer_id INT); INSERT INTO customers VALUES (7), (8); INSERT INTO orders VALUES (1, 7, 8)',
            ['orders.billing_customer_id' => 'customers.id', 'orders.customer_id' => 'customers.id']];
        yield 'WordPress' => ['CREATE TABLE wp_posts (ID BIGINT PRIMARY KEY, post_parent BIGINT); CREATE TABLE wp_postmeta (meta_id INT PRIMARY KEY, post_id BIGINT); INSERT INTO wp_posts VALUES (7, 0); INSERT INTO wp_postmeta VALUES (1, 7)',
            ['wp_postmeta.post_id' => 'wp_posts.ID']];
        yield 'the name of the key itself' => ['CREATE TABLE borrowers (borrowernumber INT PRIMARY KEY); CREATE TABLE issues (id INT PRIMARY KEY, borrowernumber INT); INSERT INTO borrowers VALUES (7); INSERT INTO issues VALUES (1, 7)',
            ['issues.borrowernumber' => 'borrowers.borrowernumber']];
        yield 'other ways to write it' => ['CREATE TABLE Category (id INT PRIMARY KEY, parent_id INT); CREATE TABLE a (id INT PRIMARY KEY, categoryId INT, fk_category INT, id_category INT); INSERT INTO Category VALUES (7, 0), (8, 7); INSERT INTO a VALUES (1, 7, 7, 7)',
            ['Category.parent_id' => 'Category.id', 'a.categoryId' => 'Category.id', 'a.fk_category' => 'Category.id', 'a.id_category' => 'Category.id']];
        yield 'values that are not there' => ['CREATE TABLE customers (id INT PRIMARY KEY); CREATE TABLE orders (id INT PRIMARY KEY, customer_id INT); INSERT INTO customers VALUES (7); INSERT INTO orders VALUES (1, 7), (2, 99)', []];
        yield 'no values' => ['CREATE TABLE customers (id INT PRIMARY KEY); CREATE TABLE orders (id INT PRIMARY KEY, customer_id INT); INSERT INTO customers VALUES (7); INSERT INTO orders VALUES (1, 0), (2, NULL)', []];
        yield 'values of another kind' => ["CREATE TABLE customers (id INT PRIMARY KEY); CREATE TABLE orders (id INT PRIMARY KEY, customer_id VARCHAR(9)); INSERT INTO customers VALUES (7); INSERT INTO orders VALUES (1, '7')", []];
        yield 'texts that can not be compared' => ["CREATE TABLE codes (code VARCHAR(9) COLLATE utf8mb4_bin PRIMARY KEY); CREATE TABLE a (id INT PRIMARY KEY, code VARCHAR(9) COLLATE utf8mb4_unicode_ci, code_id VARCHAR(9) COLLATE utf8mb4_bin); INSERT INTO codes VALUES ('x'); INSERT INTO a VALUES (1, 'x', 'x')",
            ['a.code' => 'codes.code', 'a.code_id' => 'codes.code']];
        yield 'two tables it could be' => ['CREATE TABLE a_users (id INT PRIMARY KEY); CREATE TABLE b_users (id INT PRIMARY KEY); CREATE TABLE c (id INT PRIMARY KEY, user_id INT); INSERT INTO a_users VALUES (7); INSERT INTO b_users VALUES (7); INSERT INTO c VALUES (1, 7)', []];
        yield 'with a foreign key' => ['CREATE TABLE customers (id INT PRIMARY KEY); CREATE TABLE orders (id INT PRIMARY KEY, customer_id INT, FOREIGN KEY (customer_id) REFERENCES customers(id)); INSERT INTO customers VALUES (7); INSERT INTO orders VALUES (1, 7)', []];
    }

    /** @param array<string, string> $links */
    #[DataProvider('databases')]
    public function test_links_without_a_foreign_key(string $sql, array $links): void
    {
        $database = Database::source($this->create($sql));

        self::assertSame($links, (new Links($database))->guess(Schema::of($database)));
    }
}
