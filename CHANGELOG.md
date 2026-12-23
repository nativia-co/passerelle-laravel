## 0.6.0

- Uses version 0.6 of the PHP client.
- README only: `passerelle start` sends a webhook again for 72 hours, instead of a little over an hour. No other change in the package.

## 0.5.4

- No change in the package: published with Passerelle 0.5.4.

## 0.5.3

- Comments and README only: they say what webhook delivery does today. No change in behaviour.

## 0.5.2

- First version on Packagist: `composer require nativia/passerelle-laravel`. From now on the Laravel package has the same version as the rest of Passerelle and is published with it. It requires `nativia/passerelle` `^0.5`.

## 0.2.0

- First preview: `Passerelle` client configured from `.env` and sent through Laravel's HTTP client, and a webhook route that checks the signature and dispatches each event once.
