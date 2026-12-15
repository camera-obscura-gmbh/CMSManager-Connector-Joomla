# Joomla-Connector

Der Connector unterstützt Joomla 5.4 mit PHP ab 8.1 sowie Joomla 6.2 mit PHP ab 8.3. Lade die ZIP-Datei aus den [Connector-Releases](https://github.com/camera-obscura-gmbh/CMSManager-Connector-Joomla/releases).

1. Öffne **System → Installieren → Erweiterungen** und installiere das ZIP als Paket.
2. Aktiviere unter **System → Verwalten → Plugins** das Plugin **Web Services - CMSManager Connector**, falls es nach der Installation deaktiviert ist.
3. Öffne **Komponenten → CMSManager Connector**. Erzeuge ein Token, kopiere es einmalig und aktiviere den Connector.
4. Trage den HTTPS-Endpunkt und das Token beim Anlegen oder unter **Einstellungen bearbeiten** in CMSManager ein. Speichere und klicke auf der Website-Detailseite **Jetzt abfragen**.

Joomla muss HTTPS erkennen. Der Webserver muss den `Authorization`-Header an PHP weitergeben. Die native Webservices-Route prüft für diesen Endpunkt das eigene Bearer-Token. Joomla-Konten werden nur zur Administration des Connectors verwendet. Die Abfrage liest Joomla-Tabellen für installierte Erweiterungen und zwischengespeicherte Update-Angebote.

Bei TLS-Terminierung am Reverse Proxy kann der Webserver HTTPS als serverseitiges Merkmal an PHP weitergeben. Alternativ aktiviere in Joomla „Hinter einem Load Balancer“. Der Proxy muss dann den vom Client gesendeten Header `X-Forwarded-Proto` ersetzen, genau ein Schema weitergeben und direkten Zugriff auf das Backend verhindern. Die Statusroute akzeptiert bei diesem Header ausschließlich `https` als HTTPS-Nachweis.

Wenn Joomla für einen Eintrag kein Update-Angebot gespeichert hat, zeigt CMSManager den Update-Stand als unbekannt an. Aktualisiere bei Bedarf die Update-Daten in Joomlas eigener Update-Verwaltung und frage die Website danach in CMSManager erneut ab.

Die Joomla-Komponente speichert Aktivierungsstatus, Token-Hash und letzten erfolgreichen Zugriff in der Tabelle `#__cmsmanager_connector`. Mit **Token ersetzen** oder **Token widerrufen** im Komponentenmenü kannst du den Zugang erneuern oder sperren. Nach dem Ersetzen trägst du das neue Token in CMSManager ein.

## Updates

Installiere Version 1.2.1 bei einer Erstinstallation über die reguläre ZIP-Installation von Joomla. Wenn Version 1.2.0 bereits installiert ist, kannst du über die Joomla-Erweiterungsverwaltung auf 1.2.1 aktualisieren. Joomla kann das Änderungsprotokoll der angebotenen Version und ab 1.2.1 auch der installierten Paketversion anzeigen. Die XML-Datei enthält die letzten fünf Versionen. Weitere Versionen erscheinen in der normalen Erweiterungsverwaltung. Bei regulären Updates bleiben die gespeicherten Einstellungen und das Token erhalten.

Die Update-Dateien stammen aus dem öffentlichen GitHub-Repository dieses Connectors. Sie werden ohne CMSManager-Token abgerufen. Bei vorübergehenden Fehlern kannst du die Update-Prüfung später erneut starten.

[Build und Veröffentlichung](docs/release.md) · [Connector-API v1](api/README.md) · [Sicherheitsrichtlinie](SECURITY.md) · [Lizenz GPL-2.0-or-later](LICENSE)
