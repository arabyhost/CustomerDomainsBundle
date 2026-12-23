"""What a person does in Kimai, in a real browser."""
import email
import email.policy
import os
import re
import subprocess

from playwright.sync_api import sync_playwright

PASSWORD = 'Test-only-password-1'


class Kimai:
    def __init__(self, base, folder, playwright, language='en', name='admin', **screen):
        self.base, self.folder, self.language = base, folder, language
        self.page = playwright.chromium.launch().new_context(**screen).new_page()
        self.errors = []
        self.page.on('pageerror', lambda e: self.errors.append(str(e)))
        self.open('/login')
        self.page.fill('[name=_username]', name)
        self.page.fill('[name=_password]', PASSWORD)
        self.page.locator('[name=_password]').press('Enter')
        self.page.wait_for_url(lambda url: 'login' not in url)
        # The questions a new person is asked first are not what is tested.
        self.open('/')

    def open(self, path):
        answer = self.page.goto(f'{self.base}/{self.language}{path}')
        return answer.status if answer else 0

    def text(self, selector='body'):
        return ' '.join(self.page.locator(selector).first.inner_text().split())

    def customer(self, name, number=None, **fields):
        """Writes a customer, a new one when it has no number."""
        self.open(f'/admin/customer/{number}/edit' if number else '/admin/customer/create')
        self.page.evaluate('''fields => {
            for (const [name, value] of Object.entries(fields)) {
                const field = document.querySelector(`[name$="[${name}]"]`) || document.querySelector(`[name$="[metaFields][${name}][value]"]`);
                field.value = value;
            }
            document.querySelector('[name$="[name]"]').form.submit();
        }''', {'name': name, **fields})
        self.page.wait_for_load_state()
        self.page.wait_for_url(lambda url: 'create' not in url and 'edit' not in url, timeout=15000)
        found = re.search(r'/customer/(\d+)/', self.page.url)
        return int(found.group(1)) if found else number

    def settings(self, **values):
        """Writes settings of the plugin, and gives what the page said."""
        self.open('/admin/system-config/')
        self.page.evaluate('''values => {
            let form;
            for (const [name, value] of Object.entries(values)) {
                const hidden = [...document.querySelectorAll('input[type=hidden]')].find(i => i.value === name);
                const field = document.querySelector(`[name="${hidden.name.replace('[name]', '[value]')}"]`);
                field.value = value;
                form = field.form;
            }
            form.submit();
        }''', values)
        self.page.wait_for_load_state()
        return self.text()

    def console(self, *command):
        done = subprocess.run(['php', 'bin/console', *command, '--env=prod', '--no-ansi'], cwd=self.folder, capture_output=True, text=True)
        return ' '.join((done.stdout + done.stderr).split())


def mails():
    if not os.path.exists('mails.txt'):
        return []
    read = open('mails.txt', encoding='utf-8').read().split('\n=====\n')
    return [email.message_from_string(m, policy=email.policy.default) for m in read if m.strip()]


def browser():
    return sync_playwright()


class Checks:
    bad = 0

    def __call__(self, what, good, shown=''):
        print('ok  ' if good else 'FAIL', what, '' if good else f'\n     {str(shown)[:1500]}', flush=True)
        self.bad += not good
