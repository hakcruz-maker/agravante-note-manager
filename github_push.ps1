# github_push.ps1
# Initializes a git repository in this folder, creates a GitHub repo named 'notelog', and pushes the main branch.
# Usage:
#   cd C:\xampp\htdocs\notelog\laravel_app
#   powershell -NoProfile -ExecutionPolicy Bypass -File .\github_push.ps1
# If Git is not installed, the script downloads a portable Git build locally.
# If GitHub CLI is not installed, the script can use GH_TOKEN if set.

$ErrorActionPreference = 'Stop'
$repoName = 'notelog'
$visibility = 'public'
$repoDesc = 'NoteLog Laravel application deployed from local workspace.'
$cwd = Get-Location
$gitExe = $null

function Find-Git {
    $g = Get-Command git -ErrorAction SilentlyContinue
    if ($g) { return $g.Source }
    $candidates = @(
        "$env:ProgramFiles\Git\cmd\git.exe",
        "$env:ProgramFiles(x86)\Git\cmd\git.exe",
        "$env:ProgramW6432\Git\cmd\git.exe",
        "$env:ProgramFiles\Git\bin\git.exe",
        "$env:ProgramFiles(x86)\Git\bin\git.exe",
        "$env:ProgramW6432\Git\bin\git.exe",
        "C:\xampp\htdocs\notelog\portable_git\cmd\git.exe",
        "C:\xampp\htdocs\notelog\portable_git\bin\git.exe",
        "C:\xampp\htdocs\notelog\PortableGit\cmd\git.exe",
        "C:\xampp\htdocs\notelog\PortableGit\bin\git.exe"
    )
    foreach ($path in $candidates) {
        if ($path -and (Test-Path $path)) { return $path }
    }
    return $null
}

function Find-Gh {
    $g = Get-Command gh -ErrorAction SilentlyContinue
    if ($g) { return $g.Source }
    $candidates = @(
        "$env:ProgramFiles\GitHub CLI\gh.exe",
        "$env:ProgramFiles(x86)\GitHub CLI\gh.exe",
        "$env:ProgramW6432\GitHub CLI\gh.exe",
        "$env:LOCALAPPDATA\Microsoft\WindowsApps\gh.exe"
    )
    foreach ($path in $candidates) {
        if ($path -and (Test-Path $path)) { return $path }
    }
    return $null
}

function Download-GitPortable {
    $downloadUrl = 'https://github.com/git-for-windows/git/releases/latest/download/PortableGit-64-bit.7z.exe'
    $tmpDir = Join-Path $env:TEMP 'git-portable-download'
    $installerPath = Join-Path $tmpDir 'PortableGit-64-bit.7z.exe'
    if (-Not (Test-Path $tmpDir)) { New-Item -ItemType Directory -Path $tmpDir | Out-Null }
    Write-Output "Downloading portable Git to $installerPath..."
    Invoke-WebRequest -Uri $downloadUrl -OutFile $installerPath -UseBasicParsing
    $extractDir = Join-Path $tmpDir 'git-portable'
    if (Test-Path $extractDir) { Remove-Item -Recurse -Force $extractDir }
    Write-Output "Extracting portable Git to $extractDir..."
    Start-Process -FilePath $installerPath -ArgumentList "/S","/D=$extractDir" -NoNewWindow -Wait
    $gitCandidate = Join-Path $extractDir 'cmd\git.exe'
    if (-Not (Test-Path $gitCandidate)) {
        $gitCandidate = Join-Path $extractDir 'bin\git.exe'
    }
    if (-Not (Test-Path $gitCandidate)) {
        throw "Unable to locate git.exe after extraction"
    }
    return $gitCandidate
}

$gitExe = Find-Git
if (-Not $gitExe) {
    Write-Output 'Git not found on PATH. Attempting to download portable Git...'
    $gitExe = Download-GitPortable
    Write-Output "Using git at: $gitExe"
}

function Run-Git($args) {
    & $gitExe @args
}

if (-Not (Test-Path '.git')) {
    Write-Output 'Initializing local git repository...'
    Run-Git init
} else {
    Write-Output 'Existing .git repository found.'
}

Run-Git add .
Run-Git commit -m 'Initial commit from NoteLog workspace' --allow-empty
Run-Git branch -M main

$remoteUrl = $null
$useGh = $false

$ghExe = Find-Gh
if ($ghExe) {
    $useGh = $true
    Write-Output 'GitHub CLI found. Creating repository with gh...'
    & $ghExe repo create $repoName --public --description "$repoDesc" --source . --remote origin --push --confirm
    $remoteUrl = (Run-Git remote get-url origin) -join ''
} else {
    $token = $env:GH_TOKEN
    if (-not $token) {
        Write-Output 'GitHub CLI is not installed and GH_TOKEN is not set.'
        Write-Output 'Please install GitHub CLI or set GH_TOKEN in your environment.'
        Write-Output 'Example: $env:GH_TOKEN = "ghp_..."'
        Write-Output 'Then rerun this script.'
        exit 1
    }
    Write-Output 'Creating GitHub repo via API...'
    $payload = @{
        name = $repoName
        description = $repoDesc
        private = $false
        auto_init = $false
    } | ConvertTo-Json
    $response = Invoke-RestMethod -Uri 'https://api.github.com/user/repos' -Method Post -Headers @{ Authorization = "Bearer $token"; 'User-Agent' = 'NoteLog-Deploy-Script' } -Body $payload
    $remoteUrl = $response.clone_url
    Run-Git remote add origin $remoteUrl
    Run-Git push -u origin main
}

Write-Output 'Repository created and pushed successfully.'
Write-Output "Remote URL: $remoteUrl"
