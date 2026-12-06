# XC8 Simple IDE

A minimal cross-platform desktop front-end for the Microchip **XC8 v4.00** C compiler.
Pick an MCU, edit a single `.c` file, press **Compile**, and the resulting Intel HEX
lands **next to your source** — no project files, no build directory, no simulator.

> **Documentation page:** <https://cfcbazar.cloud-ip.cc/diy/xc8_ide/index.php>

---

## Table of Contents

- [Features](#features)
- [Screenshots & Layout](#screenshots--layout)
- [Requirements](#requirements)
- [Quick Start](#quick-start)
- [Selecting a Target MCU](#selecting-a-target-mcu)
- [How Compilation Works](#how-compilation-works)
- [Configuration & Preferences](#configuration--preferences)
- [Supported Device Families](#supported-device-families)
- [Troubleshooting](#troubleshooting)
- [Project Layout](#project-layout)
- [License](#license)

---

## Features

| | |
|---|---|
| **Cross-platform** | Windows, Linux, macOS — auto-detects XC8 and DFP install paths. |
| **MCU selector** | Combobox with common PIC10/12/16/18 parts; free-text for any XC8 device. |
| **In-place HEX** | `main.c` → `main.hex` in the **same folder**, same basename. |
| **One-button build** | Saves the buffer, invokes XC8, reports the exact command + stdout/stderr. |
| **Persistent prefs** | MCU, XC8 bin dir and DFP dir saved to `~/.xc8_ide.json`. |
| **No console flash** | On Windows the compiler runs with `CREATE_NO_WINDOW`. |
| **PATH fallback** | If `xc8-cc` isn't in the configured folder, falls back to `PATH`. |

---

## Screenshots & Layout
