# SuluExtendedAccountBundle

![php workflow](https://github.com/manuxi/SuluExtendedAccountBundle/actions/workflows/php.yml/badge.svg)
![symfony workflow](https://github.com/manuxi/SuluExtendedAccountBundle/actions/workflows/symfony.yml/badge.svg)
[![License: MIT](https://img.shields.io/badge/License-MIT-yellow.svg)](https://github.com/manuxi/SuluExtendedAccountBundle/LICENSE)
![GitHub Tag](https://img.shields.io/github/v/tag/manuxi/SuluExtendedAccountBundle)
![Supports Sulu 3.0 or later](https://img.shields.io/badge/Sulu->=3.0-0088cc?color=00b2df)

A Sulu bundle to extend the account entity with company data, business hours, public holidays and company holidays.

![Company data](docs/img/additional_data.de.png)

![OPenings](docs/img/openings.de.png)

**English** | [🇩🇪 Deutsch](README.de.md)

## Documentation

- [Installation](docs/installation.md)
- [Features](docs/features.md)

## Quick Start

```console
composer require manuxi/sulu-extended-account-bundle
```

If you are **not** using Symfony Flex, register the bundle in `config/bundles.php`:

```php
return [
    //...
    Manuxi\SuluExtendedAccountBundle\SuluExtendedAccountBundle::class => ['all' => true],
];
```

Add the admin routes to `config/routes/routes_admin.yaml`:

```yaml
SuluExtendedAccountBundle:
    resource: '@SuluExtendedAccountBundle/Resources/config/routes_admin.yaml'
```

Update the database schema:

```console
php bin/console doctrine:schema:update --force
```

For detailed instructions see the [Installation Guide](docs/installation.md).

## Dependencies

This bundle requires the [SuluAdminExtrasBundle](https://github.com/manuxi/SuluAdminExtrasBundle) for the `business_hours`, `public_holidays` and `holiday_dates` content types.

> The bundle replaces the account model of Sulu (`sulu_contact.objects.account.model`). It cannot be combined with another bundle that replaces the account model as well.

## Twig Functions

The bundle provides Twig functions for frontend use:

| Function | Returns | Description |
|----------|---------|-------------|
| `is_open_now(accountId)` | `bool` | Whether the account is currently open |
| `get_business_hours(accountId)` | `array` | Full weekly schedule |
| `get_today_hours(accountId)` | `array\|null` | Today's hours |
| `is_holiday(accountId)` | `bool` | Whether today is a holiday |

All functions use the time zone of PHP on the server. Yearly company holidays may span the turn of the year; public holidays apply for the year loaded in the admin (load the new year at the turn of the year).

See [Features](docs/features.md) for usage examples.

## Configuration

There is no configuration required at this time.

## Contributing

Please feel comfortable submitting issues or pull requests. Feedback to improve the bundle is always welcome.

## License

This bundle is released under the [MIT License](LICENSE).