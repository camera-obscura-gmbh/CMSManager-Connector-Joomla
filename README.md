# Joomla-Connector

Ziel sind gepflegte Joomla-6.2-Installationen mit PHP 8.3 bis 8.5 sowie Joomla 5.4 als Übergang. Verwende die von CI gepackte Datei `cmsmanager-joomla-1.0.0.zip`.

1. Öffne **System → Installieren → Erweiterungen** und installiere das ZIP als Paket.
2. Aktiviere unter **System → Verwalten → Plugins** das Plugin **Web Services - CMSManager Connector**, falls es nach der Installation deaktiviert ist.
3. Öffne **Komponenten → CMSManager Connector**. Erzeuge ein Token, kopiere es einmalig und aktiviere den Connector.
4. Trage den HTTPS-Endpunkt und das Token beim Anlegen oder unter **Einstellungen bearbeiten** in CMSManager ein. Speichere und klicke auf der Website-Detailseite **Jetzt abfragen**.

Joomla muss HTTPS erkennen. Der Webserver muss den `Authorization`-Header an PHP weitergeben. Die native Webservices-Route prüft für diesen Endpunkt das eigene Bearer-Token. Joomla-Konten werden nur zur Administration des Connectors verwendet. Die Abfrage liest Joomla-Tabellen für installierte Erweiterungen und zwischengespeicherte Update-Angebote.
