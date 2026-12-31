<?php

declare(strict_types=1);

namespace Dbsnag\Find;

/** The kinds of personal data dbsnag knows. */
enum Kind: string
{
    case Email = 'email';
    case Phone = 'phone';
    case FirstName = 'first name';
    case LastName = 'last name';
    case FullName = 'full name';
    case Username = 'user name';
    case Birthday = 'birthday';
    case Street = 'street';
    case Postcode = 'postcode';
    case City = 'city';
    case Iban = 'bank account';
    case Card = 'card number';
    case IdNumber = 'ID number';
    case Ip = 'IP address';
    case Secret = 'password or key';
}
