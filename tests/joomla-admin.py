import os
import re
import sys
from concurrent.futures import ThreadPoolExecutor
from html.parser import HTMLParser
from http.cookiejar import CookieJar
from pathlib import Path
from threading import Barrier
from urllib.error import HTTPError
from urllib.parse import urlencode
from urllib.request import HTTPCookieProcessor, ProxyHandler, Request, build_opener


ORIGIN = "http://127.0.0.1:8099"
SECOND_ORIGIN = "http://127.0.0.1:8100"
LOGIN = "/administrator/index.php"
ADMIN = LOGIN + "?option=com_cmsmanager"
API = "/api/index.php/v1/cmsmanager/status"


class HiddenFields(HTMLParser):
    def __init__(self, html):
        super().__init__()
        self.fields = {}
        self.feed(html)

    def handle_starttag(self, tag, attrs):
        attrs = dict(attrs)
        if tag == "input" and attrs.get("type") == "hidden" and "name" in attrs:
            self.fields.setdefault(attrs["name"], attrs.get("value", ""))


def check(condition, message):
    if not condition:
        raise RuntimeError(message)


def request(browser, url, fields=None, headers=None):
    data = None if fields is None else urlencode(fields).encode()
    try:
        response = browser.open(Request(url, data, headers or {}), timeout=10)
    except HTTPError as error:
        response = error
    with response:
        return response.status, response.read().decode(), response.headers


def browser_for(username):
    browser = build_opener(ProxyHandler({}), HTTPCookieProcessor(CookieJar()))
    status, page, _ = request(browser, ORIGIN + LOGIN)
    check(status == 200 and 'name="username"' in page, "Joomla login form unavailable")
    fields = HiddenFields(page).fields
    fields.update(
        username=username,
        passwd=os.environ["CMS_ADMIN_PASSWORD"],
        option="com_login",
        task="login",
    )
    status, page, _ = request(browser, ORIGIN + LOGIN, fields)
    check(status == 200 and 'name="username"' not in page, f"Joomla login failed for {username}")
    return browser


def admin_page(browser, origin=ORIGIN):
    status, page, headers = request(browser, origin + ADMIN)
    check(status == 200, f"Connector admin page returned HTTP {status}")
    check("cmsmanager_action" in page, "Connector admin form unavailable")
    check("no-store" in headers.get("Cache-Control", ""), "Missing admin cache protection")
    csrf = [
        name for name, value in HiddenFields(page).fields.items()
        if value == "1" and re.fullmatch(r"[a-f0-9]{32}", name)
    ]
    check(len(csrf) == 1, "Connector admin form did not contain a Joomla CSRF token")
    return page, csrf[0]


def action(browser, name, csrf=None, origin=ORIGIN, expected=200):
    fields = {"cmsmanager_action": name}
    if csrf is not None:
        fields[csrf] = "1"
    status, page, headers = request(browser, origin + ADMIN, fields)
    check(status == expected, f"Admin action {name} returned HTTP {status}, expected {expected}")
    if expected == 200:
        check("no-store" in headers.get("Cache-Control", ""), "Missing cache protection for admin action")
    return page


def issued_token(page):
    matches = re.findall(r"<code>([A-Za-z0-9_-]{43})</code>", page)
    check(len(matches) == 1, "Expected exactly one newly issued token")
    return matches[0]


def api_status(token):
    browser = build_opener(ProxyHandler({}))
    status, _, _ = request(browser, ORIGIN + API, headers={
        "Accept": "application/json",
        "Authorization": "Bearer " + token,
    })
    return status


def main(output):
    admin = browser_for("sandbox")
    other_admin = browser_for("second-admin")
    delegated = browser_for("delegated")

    _, csrf = admin_page(admin)
    _, other_csrf = admin_page(other_admin, SECOND_ORIGIN)
    status, _, _ = request(delegated, ORIGIN + ADMIN)
    check(status == 403, f"Delegated admin unexpectedly got HTTP {status} from the Connector")
    # Use that user's own valid CMS token to exercise the component's ACL independently of CSRF.
    status, dashboard, _ = request(delegated, ORIGIN + LOGIN)
    check(status == 200, "Delegated admin could not open the Joomla dashboard")
    match = re.search(r'"csrf.token"\s*:\s*"([a-f0-9]{32})"', dashboard)
    check(match is not None, "Missing delegated admin's Joomla session token")
    action(delegated, "enable", match[1], expected=403)

    first = issued_token(action(admin, "rotate", csrf))
    check(first not in admin_page(admin)[0], "Token was disclosed again after issuance")
    check(api_status(first) == 403, "New token enabled a disabled Connector")
    action(admin, "enable", csrf)
    check(api_status(first) == 200, "Enabling the Connector did not enable token access")

    action(admin, "disable", expected=403)
    action(admin, "disable", other_csrf, expected=403)
    check(api_status(first) == 200, "A rejected admin action changed the Connector state")

    start = Barrier(2, timeout=5)

    def submit(browser, name, csrf_token, origin):
        start.wait()
        return action(browser, name, csrf_token, origin)

    # Separate server processes and sessions allow both writes to reach Joomla concurrently.
    with ThreadPoolExecutor(max_workers=2) as pool:
        rotate = pool.submit(submit, admin, "rotate", csrf, ORIGIN)
        disable = pool.submit(submit, other_admin, "disable", other_csrf, SECOND_ORIGIN)
        second = issued_token(rotate.result())
        disable.result()

    check(first != second, "Token rotation returned the original token")
    check(api_status(second) == 403, "Token rotation overwrote the other administrator's disable action")
    action(admin, "enable", csrf)
    check(api_status(first) == 401, "Rotated token still granted access")
    check(api_status(second) == 200, "New token did not grant access after reactivation")

    action(admin, "revoke", csrf)
    check(api_status(second) == 401, "Revoked token still granted access")
    page, _ = admin_page(admin)
    check('value="revoke"' not in page, "Revoked token still appeared as configured")

    output.write_text(issued_token(action(admin, "rotate", csrf)))
    print("Joomla admin login, ACL, CSRF, token management and concurrent settings changes passed.")


if __name__ == "__main__":
    main(Path(sys.argv[1]))
