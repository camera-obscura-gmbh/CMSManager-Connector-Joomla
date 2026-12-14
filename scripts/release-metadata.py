#!/usr/bin/env python3
"""Generate and validate the metadata of a Connector release package."""
import argparse
import hashlib
import io
from pathlib import Path
import re
from urllib.error import HTTPError, URLError
from urllib.parse import urlsplit
from urllib.request import HTTPRedirectHandler, ProxyHandler, Request, build_opener
from xml.dom.minidom import Document
import xml.etree.ElementTree as ET
import zipfile


REPOSITORY = "https://github.com/camera-obscura-gmbh/CMSManager-Connector-Joomla"
FEED = "updates.xml"
CHANGELOG = "changelog.xml"


def build_changelog(version):
    source = (Path(__file__).resolve().parents[1] / "CHANGELOG.md").read_text(encoding="utf-8")
    doc = Document()
    root = doc.appendChild(doc.createElement("changelogs"))
    sections = re.split(r"^## ", source, flags=re.M)[1:6]
    if not sections or sections[0].split()[:1] != [version]:
        raise ValueError("The changelog must start with the packaged version")
    for section in sections:
        heading, _, body = section.partition("\n")
        match = re.fullmatch(r"([0-9]+\.[0-9]+\.[0-9]+)(?: .*)?", heading)
        items = re.findall(r"^- (.+)$", body, re.M)
        if not match or not items:
            raise ValueError(f"Invalid changelog section: {heading}")
        entry = root.appendChild(doc.createElement("changelog"))
        for key, value in (("element", "pkg_cmsmanager"), ("type", "package"), ("version", match[1])):
            entry.appendChild(doc.createElement(key)).appendChild(doc.createTextNode(value))
        changes = entry.appendChild(doc.createElement("change"))
        for item in items:
            changes.appendChild(doc.createElement("item")).appendChild(doc.createCDATASection(item))
        note = entry.appendChild(doc.createElement("note"))
        link = f'<a href="{REPOSITORY}/releases">Alle Releases auf GitHub</a>'
        note.appendChild(doc.createElement("item")).appendChild(doc.createCDATASection(link))
    return doc.toprettyxml(indent="  ", encoding="utf-8")


def build_metadata(package, version, url, digest):
    with zipfile.ZipFile(io.BytesIO(package)) as archive:
        manifest = ET.fromstring(archive.read("pkg_cmsmanager.xml"))
        servers = [server.text for server in manifest.findall("updateservers/server")]
        if manifest.findtext("version") != version or servers != [f"{REPOSITORY}/releases/latest/download/{FEED}"]:
            raise ValueError("The Joomla package manifest and release metadata differ")
        if manifest.findtext("changelogurl") != f"{REPOSITORY}/releases/latest/download/{CHANGELOG}":
            raise ValueError("Unexpected Joomla changelog URL")
        for filename, xml in (("com_cmsmanager.zip", "com_cmsmanager.xml"),
                              ("plg_webservices_cmsmanager.zip", "cmsmanager.xml")):
            with zipfile.ZipFile(io.BytesIO(archive.read(filename))) as extension:
                if ET.fromstring(extension.read(xml)).findtext("version") != version:
                    raise ValueError(f"The embedded Joomla version in {filename} differs")
                if filename == "com_cmsmanager.zip":
                    settings = extension.read("admin/src/Service/Settings.php").decode()
                    if f"const VERSION = '{version}';" not in settings:
                        raise ValueError("The Joomla Connector version differs")

    updates = ET.Element("updates")
    for cms_version, php in (("5.4", "8.1"), ("6.2", "8.3")):
        item = ET.SubElement(updates, "update")
        fields = {
            "name": "CMSManager Connector", "description": "Read-only CMS and extension inventory",
            "element": "pkg_cmsmanager", "type": "package", "version": version,
            "changelogurl": f"{REPOSITORY}/releases/download/v{version}/{CHANGELOG}",
            "client": "site", "php_minimum": php, "sha256": digest,
        }
        for key, value in fields.items():
            ET.SubElement(item, key).text = value
        downloads = ET.SubElement(item, "downloads")
        ET.SubElement(downloads, "downloadurl", type="full", format="zip").text = url
        ET.SubElement(item, "targetplatform", name="joomla", version=rf"^{re.escape(cms_version)}(?:\.|$)")
    ET.indent(updates)
    return ET.tostring(updates, encoding="utf-8", xml_declaration=True)


class ReleaseRedirects(HTTPRedirectHandler):
    max_redirections = 2
    max_repeats = 1

    def __init__(self, release_url):
        self.release_url = release_url

    def redirect_request(self, req, fp, code, msg, headers, newurl):
        target = urlsplit(newurl)
        asset = (
            target.scheme == "https"
            and target.netloc == "release-assets.githubusercontent.com"
            and target.path.startswith("/github-production-release-asset/")
            and not target.fragment
        )
        if newurl != self.release_url and not asset:
            raise ValueError("Unexpected GitHub release redirect")
        return super().redirect_request(req, fp, code, msg, headers, newurl)


def verify_download(url, expected, release_url):
    opener = build_opener(ProxyHandler({}), ReleaseRedirects(release_url))
    request = Request(url, headers={"Accept": "application/octet-stream"})
    try:
        with opener.open(request, timeout=10) as response:
            if response.status != 200 or response.read(len(expected) + 1) != expected:
                raise ValueError("Published file does not match the tested artifact")
    except HTTPError as exc:
        raise ValueError(f"GitHub release download returned HTTP {exc.code}") from None
    except URLError:
        raise ValueError("GitHub release download failed") from None


def verify_or_write(directory, tag, published):
    archives = sorted(directory.glob("cmsmanager-joomla-*.zip"))
    if len(archives) != 1:
        raise ValueError("Expected exactly one Connector ZIP")
    archive, = archives
    match = re.fullmatch(r"cmsmanager-joomla-([0-9]+\.[0-9]+\.[0-9]+)\.zip", archive.name)
    if not match:
        raise ValueError("Expected a stable three-part package version")
    version = match[1]
    if tag is not None and tag != f"v{version}":
        raise ValueError("The tag and package version differ")
    url = f"{REPOSITORY}/releases/download/v{version}/{archive.name}"
    package = archive.read_bytes()
    digest = hashlib.sha256(package).hexdigest()
    metadata = build_metadata(package, version, url, digest)
    files = {FEED: metadata, CHANGELOG: build_changelog(version),
             "SHA256SUMS": f"{digest}  {archive.name}\n".encode("ascii")}
    for name, expected in files.items():
        path = directory / name
        if tag is None:
            path.write_bytes(expected)
        elif path.read_bytes() != expected:
            raise ValueError(f"{name} does not match the reviewed ZIP, version or release URL")
    if published:
        for name in (FEED, CHANGELOG):
            versioned_feed = f"{REPOSITORY}/releases/download/{tag}/{name}"
            verify_download(f"{REPOSITORY}/releases/latest/download/{name}", files[name], versioned_feed)
        verify_download(url, package, url)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("directory", type=Path)
    parser.add_argument("--verify-tag", help="Validate the packaged release for this tag")
    parser.add_argument("--published", action="store_true", help="Also compare the public feed and ZIP")
    args = parser.parse_args()
    if args.published and not args.verify_tag:
        parser.error("--published requires --verify-tag")
    try:
        verify_or_write(args.directory, args.verify_tag, args.published)
    except (OSError, ValueError, KeyError, zipfile.BadZipFile, ET.ParseError) as exc:
        parser.exit(1, f"Release validation failed: {exc}\n")


if __name__ == "__main__":
    main()
