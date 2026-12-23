"""real.py <address of Kimai> <its folder> <folder for pictures>: the real registries, and pictures of the pages."""
import re
import sys

from kimai import Checks, Kimai, browser

base, site, pictures = sys.argv[1:4]
ok = Checks()

with browser() as playwright:
    admin = Kimai(base, site, playwright, viewport={'width': 1280, 'height': 760}, device_scale_factor=1.5)
    for name, homepage, more in (('Kimai', 'https://www.kimai.org', ''), ('Symfony', 'https://symfony.com', 'twig.symfony.com, php.net'),
                                 ('Wikimedia', 'https://www.wikipedia.org', 'wikimedia.org'), ('Python', 'https://www.python.org', ''), ('DENIC', 'https://www.denic.de', '')):
        number = admin.customer(name, homepage=homepage, customer_domains=more)
    admin.settings(**{'customer_domains.email': 'owner@example.com', 'customer_domains.domain_days': '30, 14, 7, 1', 'customer_domains.certificate_days': '7, 1'})
    print(admin.console('kimai:customer-domains:check', '--all'))
    admin.open('/customer-domains')
    page = admin.text('#customer_domains')
    print(page)
    ok('real registries gave dates', len(re.findall(r'days left: \d+', page)) >= 9, page)
    ok('and DENIC keeps its own', 'www.denic.de the registry does not publish the date' in page, page)
    admin.page.screenshot(path=f'{pictures}/list.png')
    admin.customer('Symfony', number - 3, homepage='https://symfony.com')
    admin.open(f'/admin/customer/{number - 3}/details')
    admin.page.locator('#customer_domains').scroll_into_view_if_needed()
    admin.page.screenshot(path=f'{pictures}/customer.png')
    admin.open('/admin/system-config/edit/customer_domains')
    admin.page.screenshot(path=f'{pictures}/settings.png')
    admin.open(f'/admin/customer/{number - 3}/edit')
    field = admin.page.locator('[name$="[metaFields][customer_domains][value]"]')
    field.scroll_into_view_if_needed()
    admin.page.screenshot(path=f'{pictures}/field.png')
    ok('the field is there to be filled', field.is_visible())
    admin.language = 'ar'
    admin.open('/customer-domains')
    admin.page.screenshot(path=f'{pictures}/list-ar.png')
sys.exit(1 if ok.bad else 0)
