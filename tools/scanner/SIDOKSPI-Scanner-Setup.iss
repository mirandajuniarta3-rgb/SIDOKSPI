#define AppName "SIDOKSPI Scanner Bridge"
[Setup]
AppId=SIDOKSPI.ScannerBridge
AppName={#AppName}
AppVersion=1.0.0
DefaultDirName={localappdata}\SIDOKSPI\ScannerBridge
PrivilegesRequired=lowest
DisableProgramGroupPage=yes
OutputDir=..\..\public\downloads
OutputBaseFilename=SIDOKSPI-Scanner-Setup
Compression=lzma2
SolidCompression=yes
WizardStyle=modern
UninstallDisplayName={#AppName}
[Files]
Source: "Start-SIDOKSPI-Scanner.ps1"; DestDir: "{app}"; Flags: ignoreversion
Source: "Scanner-WIA-Worker.ps1"; DestDir: "{app}"; Flags: ignoreversion
[Icons]
Name: "{userstartup}\SIDOKSPI Scanner Bridge"; Filename: "{sys}\WindowsPowerShell\v1.0\powershell.exe"; Parameters: "-NoProfile -NonInteractive -STA -WindowStyle Hidden -ExecutionPolicy Bypass -File ""{app}\Start-SIDOKSPI-Scanner.ps1"" -AllowedOrigin ""https://sidokspi.tirtapinang.id"""; WorkingDir: "{app}"
[Run]
Filename: "{sys}\WindowsPowerShell\v1.0\powershell.exe"; Parameters: "-NoProfile -NonInteractive -STA -WindowStyle Hidden -ExecutionPolicy Bypass -File ""{app}\Start-SIDOKSPI-Scanner.ps1"" -AllowedOrigin ""https://sidokspi.tirtapinang.id"""; Flags: nowait runhidden
[Code]
function BridgeListening(): Boolean;
var ResultCode: Integer;
begin
  Result := True;
  if Exec(ExpandConstant('{sys}\WindowsPowerShell\v1.0\powershell.exe'), '-NoProfile -NonInteractive -Command "if (Get-NetTCPConnection -LocalPort 17863 -State Listen -ErrorAction SilentlyContinue) { exit 1 } else { exit 0 }"', '', SW_HIDE, ewWaitUntilTerminated, ResultCode) then
    Result := ResultCode <> 0;
end;
function PrepareToInstall(var NeedsRestart: Boolean): String;
begin
  Result := '';
  if BridgeListening() then
    Result := 'Scanner Bridge masih aktif. Tutup bridge lama sebelum melanjutkan instalasi.';
end;
function InitializeUninstall(): Boolean;
begin
  Result := not BridgeListening();
  if not Result then
    MsgBox('Scanner Bridge masih aktif. Hentikan proses bridge sebelum uninstall.', mbInformation, MB_OK);
end;
