# Customer Domains for Kimai

For freelancers and agencies who look after their customers' websites. The plugin reads when the domain and the SSL certificate of every customer expire, shows the dates in [Kimai](https://www.kimai.org), and writes an email before they arrive.

There is nothing to register for and no key to enter.

![The dates of every customer's domains and certificates in Kimai](https://raw.githubusercontent.com/arabyhost/CustomerDomainsBundle/main/.github/list.png)

## Which domains

- The **homepage** in a customer's details. Nothing else has to be written.
- **More domains**, a field of the plugin in the same form: `example.com, shop.example.org`.

Every address shows the date of its domain and of its certificate, the closest first. A customer's own page has a box with only theirs.

## Install

The plugin needs Kimai 2.40 or later. Put it in `var/plugins`:

```bash
cd /path/to/kimai/
git clone -b 1.0.0 --depth 1 https://github.com/arabyhost/CustomerDomainsBundle.git var/plugins/CustomerDomainsBundle
bin/console kimai:reload --env=prod
```

Without git, download `CustomerDomainsBundle-1.0.0.zip` from the [releases](https://github.com/arabyhost/CustomerDomainsBundle/releases), unpack it there and run the last line.

Then have it read the dates every day, with a cronjob of the user that runs Kimai:

```bash
0 7 * * * /path/to/kimai/bin/console kimai:customer-domains:check --env=prod
```

Without the cronjob, the button on the page reads the dates, and no emails are sent.

## Settings

In **System > Settings > Customer domains**:

| Setting | What it is |
| --- | --- |
| Email | Where to write. Several addresses are separated by commas. Empty means no emails |
| Days before a domain expires | One email on each of these days: `30, 14, 7, 1` |
| Days before a certificate expires | `7, 1`. Most certificates renew by themselves about a month before, so a large number would worry you for nothing |

The emails leave through Kimai's own mail settings, in the default language of its users, and name the customer each date belongs to.

## Permissions

`view_customer_domains` shows the page, the button and the box. Administrators and super administrators have it from the start. Everyone sees only the customers that Kimai shows them.

## How it reads the dates

- **The domain's** comes from its own registry, over [RDAP](https://about.rdap.org/), the public service that replaced WHOIS. Some registries, such as those of `.de` and `.eu`, do not publish the date, and the plugin says so.
- **The certificate's** comes from the website itself, as a visitor's browser sees it.

A registry gets the name of the domain and nothing else. No name of a customer, and nothing about your Kimai, goes to us or to anyone else. A far date is read once a week, a close one every day. The dates are kept in `var/data/customer-domains.json`.

## Languages

English, German, French, Spanish and Arabic.

## Tests

Each change runs on real installations of Kimai 2.40, 2.60, 2.77 and its main branch, with PHP 8.2 to 8.5, in a real browser, and through Kimai's own rules for code. See [tests](https://github.com/arabyhost/CustomerDomainsBundle/tree/main/tests).

## Questions

[Open an issue](https://github.com/arabyhost/CustomerDomainsBundle/issues) or write to support@arabyhost.com.

## License

MIT. Made by [ArabyHost](https://arabyhost.com/en/), a web host and domain seller from Cairo.
