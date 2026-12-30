# SIDOKSPI Scanner Bridge (Windows WIA)

This bridge runs on the **same Windows PC as the scanner and browser**. It never uploads a file directly to Google Drive. It communicates with the exact configured web origin on loopback only, and accepts an ephemeral session token. SIDOKSPI's normal upload form handles the final PDF.

## One-time setup (each Windows user / scanner computer)

From the SIDOKSPI repository, open Windows PowerShell:

```powershell
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\tools\scanner\Install-SIDOKSPI-Scanner.ps1
```

Enter the exact trusted website origin (without a path). The installer saves a per-user Windows Startup shortcut and launches the bridge minimized. Close an older bridge first. No token entry is required: opening Scan Berkas negotiates a session with the loopback bridge and detects WIA scanners automatically. Select the scanner and click Scan; repeat for subsequent pages, then finish and submit the form normally.

If the website origin changes, stop the existing bridge and rerun the installer. To remove automatic startup, delete only the SIDOKSPI Scanner Bridge shortcut in the user's Windows Startup folder. To start manually for troubleshooting:

```powershell
powershell.exe -NoProfile -STA -ExecutionPolicy Bypass -File .\tools\scanner\Start-SIDOKSPI-Scanner.ps1
```

Enter the trusted origin once. Keep the window open/minimized. The session token is handled in memory, only delivered to the configured exact origin using a non-simple CORS request. Scan requests still require the token. This is an origin boundary, not protection from malicious code already running on the trusted site or computer. Never expose port 17863 to the LAN or Internet.

## Limits / troubleshooting

- Requires a Windows WIA-compatible scanner driver; USB and network scanners are supported only if WIA detects and can scan from them.
- The first iteration uses the scanner driver's default scan area and flatbed/default source. Automatic feeder, custom paper size and vendor-specific controls are not implemented. Each scan captures a single page.
- Windows may require an HTTP URL reservation for the exact loopback address. If the script reports Access is denied, report that error before changing Windows network settings. Do not open a firewall port or bind to all addresses.
- Chrome/Edge may ask permission to connect to the local network, especially from the hosted HTTPS site. Only approve the expected SIDOKSPI site. If the browser rejects the connection, check the exact origin, bridge window and browser permissions.
- PDF size limits remain 20 MB for Dokumen and 10 MB for SK. If the PDF is too large, reduce resolution or remove pages.
- If a WIA scan returns an error, verify physical connectivity, driver and Windows Scan capability. Windows Scan can confirm the driver independently.
- Actual scanner support and browser compatibility must be validated with the HP Ink Tank device on the target Windows PC. No camera input is used.

- Device enumeration is not an online check. The web client probes the selected WIA device by opening its scan item and reading resolution properties; only success enables Scan. Some drivers may return cached capabilities, so even that probe is not definitive evidence of physical reachability; successful image transfer is the final check.
- Isolated STA workers limit device listing to 8 seconds, probing to 12 seconds, and scanning to 90 seconds. On timeout only the worker process is stopped; a driver may remain busy briefly. Retry detection, and keep already scanned pages if another page fails.

## Professional scan settings

The bridge reports supported values for DPI (up to 600), color mode, driver paper sizes, brightness, contrast and optional auto-deskew from the selected WIA item. If a driver does not expose an option, SIDOKSPI leaves the setting at driver default. The single-image transfer workflow supports manually flipping sheets and scanning book pages on a flatbed. Automatic ADF/duplex multi-image capture is not implemented; load one loose sheet at a time. Never feed a bound book into an ADF. The browser uses the selected DPI to preserve physical page dimensions in the PDF. Restart the local bridge after this upgrade.

## Paper dimensions and page order

Drag a thumbnail above or below another thumbnail to set PDF order (keyboard: Alt + Up/Down). Driver paper size and optional WIA X/Y extent settings are discovered; a listed extent size must also pass live validation at the selected DPI. F4 is 210 x 330 mm. The preview and PDF use the chosen page dimensions without stretching or clipping the captured image. If the scan returned a different physical area, a warning appears; no content is automatically cropped. Default/auto size uses the actual image dimensions at scan DPI. Restart the bridge after updating.
