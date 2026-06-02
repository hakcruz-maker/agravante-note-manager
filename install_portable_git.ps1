# install_portable_git.ps1
# Downloads portable Git to the workspace so git can be used without a system install.
$ErrorActionPreference = 'Stop'
$out = Join-Path $PSScriptRoot 'portable-git-64.7z.exe'
if (-not (Test-Path $out)) {
    Write-Output "Downloading portable Git to $out"
    Invoke-WebRequest -Uri 'https://github.com/git-for-windows/git/releases/latest/download/PortableGit-64-bit.7z.exe' -OutFile $out -UseBasicParsing
} else {
    Write-Output "Already downloaded: $out"
}
Write-Output "Portable Git installer path: $out"