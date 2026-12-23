"""test.py <address of Kimai> <its folder>, run in the folder above it, with fake.py running."""
import glob
import json
import os
import re
import subprocess
import sys

from kimai import Checks, Kimai, browser, mails

base, site = sys.argv[1:3]
ok = Checks()
CHECK = 'kimai:customer-domains:check'


def rows(kimai):
    kimai.open('/customer-domains')
    return [' '.join(r.split()) for r in kimai.page.locator('#customer_domains tbody tr').all_inner_texts()]


def asked():
    return open('asked.txt').read().split() if os.path.exists('asked.txt') else []


def older(**ages):
    """Makes the readings older, in days."""
    kept = json.load(open(KEPT))
    for part, days in ages.items():
        for one in kept[part].values():
            one['checked'] -= days * 86400
    json.dump(kept, open(KEPT, 'w'))


with browser() as playwright:
    admin = Kimai(base, site, playwright)
    ok('it is in the menu', admin.page.locator('a[href$="/en/customer-domains"]').count() > 0)
    admin.open('/customer-domains')
    ok('without customers, it says what to do', 'No customer has a domain yet' in admin.text(), admin.text())
    ok('and that no email is set', 'no email address is set' in admin.text(), admin.text())

    alpha = admin.customer('Alpha Studio', homepage='https://docs.github.com/en', customer_domains='www.python.org, 127.0.0.1 localhost <b>x</b>')
    admin.customer('Beta & Sons', homepage='http://www.bbc.co.uk')
    admin.customer('Gamma', homepage='https://www.nodate.com', customer_domains='no-such-name-here.com')
    admin.customer('Delta', homepage='https://github.com')
    admin.customer('No domain', homepage='http://192.168.1.20/app')
    page = rows(admin)
    ok('every address, once for each customer', len(page) == 6 and all('not read yet' in r for r in page), page)

    admin.page.click('#customer_domains button[type=submit]')
    admin.page.wait_for_load_state()
    said = admin.page.get_by_text('The dates are up to date')
    said.wait_for(timeout=5000)
    ok('the button reads them, and says so', said.is_visible(), admin.text())
    KEPT, = glob.glob(f'{site}/var/data/customer-domains.json')
    page = rows(admin)
    print('\n'.join(page))
    ok('the closest is first', len(page) == 6 and all('days left: 5' in r for r in page[:2]), page)
    ok('a name under a domain shows the domain', any(re.match(r'Alpha Studio docs\.github\.com github\.com \S+ days left: 5 ', r) for r in page), page)
    ok('a name under co.uk', any(re.match(r'Beta & Sons www\.bbc\.co\.uk bbc\.co\.uk \S+ days left: 90 ', r) for r in page), page)
    ok('a far date', any(re.match(r'Alpha Studio www\.python\.org python\.org \S+ days left: 200 ', r) for r in page), page)
    ok('a private date', any('www.nodate.com nodate.com the registry does not publish the date' in r for r in page), page)
    ok('an unknown name', any('no-such-name-here.com no such domain no certificate could be read' in r for r in page), page)
    ok('the certificates, from the sites themselves', len(re.findall(r'days left: \d+', ' '.join(page))) >= 7, page)
    ok('one question for a domain two customers share', asked().count('github.com') == 1, asked())
    before = len(asked())
    admin.page.click('#customer_domains button[type=submit]')
    admin.page.wait_for_load_state()
    ok('pressed twice, it asks nothing again', len(asked()) == before, asked())

    admin.open(f'/admin/customer/{alpha}/details')
    box = admin.text('#customer_domains')
    ok('a box on the page of the customer', 'docs.github.com' in box and 'www.python.org' in box and 'bbc' not in box, box)
    ok('no trace of the field that was not a domain', '<b>' not in box and 'localhost' not in box, box)

    said = admin.settings(**{'customer_domains.email': 'not an address'})
    ok('a wrong email address is refused', 'not valid' in said.lower() or 'error' in said.lower(), said[:600])
    ok('without an address, no email', 'No email address is set' in admin.console(CHECK) and mails() == [], mails())
    admin.settings(**{'customer_domains.email': 'owner@example.com, second@example.com', 'customer_domains.domain_days': '30, 14, 7, 3, 1', 'customer_domains.certificate_days': '1'})
    admin.open('/customer-domains')
    ok('the note about the email is gone', 'no email address is set' not in admin.text(), admin.text())

    said = admin.console(CHECK)
    ok('the daily command writes', 'Wrote about 1 dates' in said and len(mails()) == 1, said)
    if mails():
        mail, text = mails()[0], mails()[0].get_content()
        print(mail['subject'], '\n', text)
        ok('about the domain, to both', re.match(r'The domain github\.com expires on \d{4}-\d\d-\d\d \(days left: 5\)$', mail['subject']) and mail['to'] == 'owner@example.com, second@example.com', mail)
        ok('with the customers it belongs to', '  Alpha Studio, Delta\n' in text and 'python' not in text, text)
    ok('not again the same day', 'Wrote about 0 dates' in admin.console(CHECK) and len(mails()) == 1, mails())

    older(addresses=1, domains=1)
    before = asked()
    admin.console(CHECK)
    new = asked()[len(before):]
    ok('the next day it asks only for a close date or a missing one', 'github.com' in new and 'python.org' not in new and 'bbc.co.uk' not in new and 'nodate.com' not in new, new)
    ok('and the list of registries is kept', 'dns.json' not in new, new)
    older(addresses=8, domains=8)
    before = asked()
    admin.console(CHECK)
    ok('a far date is read once a week', {'python.org', 'bbc.co.uk', 'nodate.com'} <= set(asked()[len(before):]), asked()[len(before):])

    for left, expected, subject in ((2, 2, 'days left: 2'), (-1, 3, 'expired on'), (365, 3, ''), (6, 4, 'days left: 6')):
        open('days-github.com', 'w').write(str(left))
        older(addresses=1, domains=1)
        # The day before a renewal and the day after are two different dates.
        admin.console(CHECK, '--all')
        ok(f'days left {left}: {expected} emails in all', len(mails()) == expected and (not subject or subject in mails()[-1]['subject']), [m['subject'] for m in mails()])

    ok('an administrator sees it', len(rows(Kimai(base, site, playwright, name='lead'))) == 6)
    lead = Kimai(base, site, playwright, name='teamlead')
    ok('and a team lead who was given the permission', len(rows(lead)) == 6, lead.text())
    subprocess.run(['mysql', '-h', '127.0.0.1', '-u', 'root', '-pkimai', 'kimai', '-e',
                    "INSERT INTO kimai2_teams (name) VALUES ('Others'); INSERT INTO kimai2_customers_teams (customer_id, team_id) SELECT c.id, t.id FROM kimai2_customers c, kimai2_teams t WHERE c.name = 'Delta'"], check=True)
    ok('but not the customers of a team they are not in', len(rows(lead)) == 5 and 'Delta' not in lead.text('#customer_domains'), rows(lead))
    ok('the super administrator still does', len(rows(admin)) == 6, rows(admin))
    worker = Kimai(base, site, playwright, name='worker')
    ok('a user does not', worker.open('/customer-domains') == 403 and worker.open('/') == 200 and worker.page.locator('a[href$="/customer-domains"]').count() == 0)
    status = admin.page.request.post(f'{base}/en/customer-domains/check', form={'_token': 'wrong'}).status
    ok('a press that did not come from the page is refused', status == 403, status)

    for language, title in (('de', 'Kunden-Domains'), ('fr', 'Domaines des clients'), ('es', 'Dominios de clientes'), ('ar', 'نطاقات العملاء')):
        admin.language = language
        admin.open('/customer-domains')
        ok(f'its texts in {language}', title in admin.text('#customer_domains') and 'customer_domains.' not in admin.text(), admin.text())
    admin.language = 'en'

    subprocess.run(['pkill', '-f', 'fake.py'])
    older(addresses=1, domains=1)
    admin.console(CHECK, '--all')
    ok('a registry that is down does not erase the dates', any('github.com' in r and 'days left: 6' in r for r in rows(admin)), rows(admin))
    admin.customer('Alpha Studio', alpha, homepage='', customer_domains='')
    admin.console(CHECK)
    ok('an address no customer has is forgotten', 'docs.github.com' not in open(KEPT).read() and 'www.bbc.co.uk' in open(KEPT).read(), open(KEPT).read())
    ok('no script error in the browser', admin.errors == [], admin.errors)

log = ''.join(open(f, encoding='utf-8').read() for f in ['php.log', *glob.glob(f'{site}/var/log/prod*.log')] if os.path.exists(f))
ours = [line for line in log.splitlines() if 'ustomerDomains' in line and 'AccessDenied' not in line]
ok('no complaint in the logs', ours == [], '\n'.join(ours[:5]))
sys.exit(1 if ok.bad else 0)
