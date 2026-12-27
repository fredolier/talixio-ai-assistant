; Talia's installer for Windows (Inno Setup): for the person's own account, without an administrator, without a question; over
; an earlier version, in place. The assistant writes its address at the end of this program when it serves it (TaliaPc::MARK):
; it is left for Talia (PcAccount), who then has nothing to ask.
;   iscc /DNumber=1.313.0 /DFrom=<the app's folder> /O<where to> installer.iss

[Setup]
AppId={{3E5E2B0B-6C0B-4B57-9F2D-6A1F5B9C7E11}
AppName=Talia
AppVersion={#Number}
AppPublisher=Talixio
VersionInfoVersion={#Number}
DefaultDirName={localappdata}\Programs\Talia
PrivilegesRequired=lowest
ArchitecturesAllowed=x64compatible
ArchitecturesInstallIn64BitMode=x64compatible
DisableWelcomePage=yes
DisableDirPage=yes
DisableProgramGroupPage=yes
DisableReadyPage=yes
DisableFinishedPage=yes
ShowLanguageDialog=no
WizardStyle=modern
SetupIconFile=src\main\resources\talia.ico
UninstallDisplayIcon={app}\Talia.exe
OutputBaseFilename=talia-pc
Compression=lzma2/max
SolidCompression=yes

[Languages]
Name: "en"; MessagesFile: "compiler:Default.isl"
Name: "fr"; MessagesFile: "compiler:Languages\French.isl"

[InstallDelete]
Type: filesandordirs; Name: "{app}\app"
Type: filesandordirs; Name: "{app}\runtime"

[Files]
Source: "{#From}\*"; DestDir: "{app}"; Flags: recursesubdirs ignoreversion

[Icons]
Name: "{autoprograms}\Talia"; Filename: "{app}\Talia.exe"
Name: "{autodesktop}\Talia"; Filename: "{app}\Talia.exe"

[Registry]
; written by Talia's own setting « Open Talia with Windows » (Startup.kt); gone with her
Root: HKCU; Subkey: "Software\Microsoft\Windows\CurrentVersion\Run"; ValueType: none; ValueName: "Talia"; Flags: uninsdeletevalue

[Run]
Filename: "{app}\Talia.exe"; Flags: nowait skipifsilent

[UninstallRun]
Filename: "{app}\Talia.exe"; Parameters: "--quit"; RunOnceId: "quit"

[UninstallDelete]
; the connection to the assistant does not stay behind
Type: filesandordirs; Name: "{userappdata}\Talia"

[Code]
const
  Mark = 'TALIXIO-ADDRESS ';
  TailSize = 2048;

function Address(): String;
var
  F: TFileStream;
  Tail: AnsiString;
  At: Integer;
begin
  Result := '';
  F := TFileStream.Create(ExpandConstant('{srcexe}'), fmOpenRead or fmShareDenyNone);
  try
    F.Seek(-TailSize, soFromEnd);
    SetLength(Tail, TailSize);
    F.ReadBuffer(Tail, TailSize);
  finally
    F.Free;
  end;
  At := Pos(#10 + Mark, Tail);
  if At > 0 then
    Result := Trim(Copy(String(Tail), At + 1 + Length(Mark), TailSize));
end;

function PrepareToInstall(var NeedsRestart: Boolean): String;
var
  Code: Integer;
begin
  Result := '';
  if FileExists(ExpandConstant('{app}\Talia.exe')) then
    Exec(ExpandConstant('{app}\Talia.exe'), '--quit', '', SW_HIDE, ewWaitUntilTerminated, Code);
end;

procedure CurStepChanged(CurStep: TSetupStep);
var
  From: String;
begin
  if CurStep <> ssPostInstall then
    exit;
  From := Address();
  if From = '' then
    exit;
  ForceDirectories(ExpandConstant('{userappdata}\Talia'));
  SaveStringToFile(ExpandConstant('{userappdata}\Talia\address.txt'), AnsiString(From), False);
end;
