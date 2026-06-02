# install_git_gh.ps1
# Installs Git and GitHub CLI using winget.
# Run this as Administrator if prompted.

$ErrorActionPreference = 'Stop'

function Check-Command([string]$name) {
    $cmd = Get-Command $name -ErrorAction SilentlyContinue
    return $null -ne $cmd
}

if (-not (Check-Command 'winget')) {
    Write-Error 'winget is not available. Please install Git and GitHub CLI manually from https://winget.run or via their installers.'
    exit 1
}

if (-not (Check-Command 'git')) {
    Write-Output 'Installing Git...'
    winget install --id Git.Git -e --source winget --accept-source-agreements --accept-package-agreements
} else {
    Write-Output 'Git is already installed.'
}

if (-not (Check-Command 'gh')) {
    Write-Output 'Installing GitHub CLI...'
    winget install --id GitHub.cli -e --source winget --accept-source-agreements --accept-package-agreements
} else {
    Write-Output 'GitHub CLI is already installed.'
}

Write-Output 'Installation complete. Please restart PowerShell or open a new terminal session if needed.'
Write-Output 'Verify with: git --version; gh --version'