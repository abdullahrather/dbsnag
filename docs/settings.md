# Settings

`dbsnag.json` holds what only you can know about your database. `dbsnag scan --save` writes it with the open questions, and keeps the answers that are already there. It holds names of tables and columns, but no values, so it can go into your repository.

```json
{
    "rows": {"customers": 100},
    "links": {"orders.customer_id": "customers.id"},
    "allowed": {"shops.contact": "the address is on our website"},
    "tables": {
        "customers": {"town": "city", "tier": "keep"},
        "orders": {"note": "text", "payload": {"client.name": "full name"}},
        "*": {"description": "keep"}
    }
}
```

## tables: what is in a column

| Answer | What happens |
|---|---|
| `email`, `phone`, `first name`, `last name`, `full name`, `user name`, `birthday`, `street`, `postcode`, `city`, `bank account`, `card number`, `ID number`, `IP address`, `password or key` | Every value becomes a made-up one of this kind. |
| `keep` | Nothing personal in it: copied as it is. |
| `text` | A text in which people may be mentioned. What is recognised in it gets replaced, the rest stays. Names from other columns are recognised too, and logins when they are the whole text. |
| `filler` | Every word and digit of the text becomes another one. The safe choice for notes and messages. |
| `empty` | Left out. The column gets NULL, or an empty text. |

`ID number` also suits everything that only has to keep its form, such as customer numbers: letters stay letters, digits stay digits, and different values stay different.

A column with JSON has its fields, such as `client.name`. `*` stands for each entry of a list. `keep`, `filler` and `empty` can also be said for the whole column.

Values written by PHP's `serialize()`, as in WordPress, get one answer for the whole column. `text` also goes by the names inside, such as `billing_first_name`, and the lengths are corrected, so the application can still read them.

The table `*` stands for all tables. What is said about a single table counts more. An answer also counts more than what dbsnag found itself, so this is the way to correct a false alarm.

An open question starts with a `?`. `copy` refuses to start while there is one.

## rows: a smaller copy

Where to start: a number of rows, or a condition in SQL such as `"created_at > '2026-01-01'"`. Then it takes

1. everything that belongs to these rows, such as the orders of a customer,
2. every row those need, such as the products in the orders, but not the other orders of these products,
3. of all other tables, the rows whose links lead to something in the copy.

To leave a table out, start with 0 of its rows. It still gets those that others need.

## links: tables without foreign keys

A smaller copy has to know which tables belong together. Where no foreign key says so, dbsnag suggests links by name and content, and you confirm them: take away the `? `, or write `"no"`. You can add links it didn't see.

## allowed: a real value that may stay

If a replaced value also stands in a column you keep, `copy` ends with an error and names the column. If that is fine, say why here. The reason is shown in every report.
