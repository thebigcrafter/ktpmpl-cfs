# ktpmpl-cfs

[![DevTools build](https://github.com/thebigcrafter/ktpmpl-cfs/actions/workflows/build.yml/badge.svg?branch=main)](https://github.com/thebigcrafter/ktpmpl-cfs/actions/workflows/build.yml) [![CI Check](https://github.com/thebigcrafter/ktpmpl-cfs/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/thebigcrafter/ktpmpl-cfs/actions/workflows/ci.yml) [![License](https://img.shields.io/github/license/thebigcrafter/ktpmpl-cfs?label=License)](LICENSE) [![Latest release](https://img.shields.io/github/v/release/thebigcrafter/ktpmpl-cfs?label=Latest%20release)](https://github.com/thebigcrafter/ktpmpl-cfs/releases/latest) [![Discord](https://img.shields.io/discord/1087729577004122112?label=Discord&color=5865F2&logo=discord)](https://discord.gg/PykBfE2TZ9)

> [!IMPORTANT]
> The `main` branch of thebigcrafter's ktpmpl-cfs virion is tailored mainly to work with the [Axolotl-PM](https://github.com/axolotl-pm/PocketMine-MP) server software. Support on other post-PMMP forks is not guaranteed or endorsed by thebigcrafter. If you would like to expand support into other post-PMMP forks, consider forking the [*`pm5-pmmp`*](https://github.com/thebigcrafter/ktpmpl-cfs/tree/pm5-pmmp) branch (which will bring you back to the original PMMP 5 version) into a new repository.

A virion with common utilities for Axolotl-PM plugins maintained by KygekTeam.

## Features

- Check and replace outdated configuration files
- Check plugin versions against the preserved Poggit Archive catalog
- Includes the [UpdateNotifier](https://github.com/Ifera/UpdateNotifier) update notification implementation

Poggit Archive is a preserved snapshot, so its release information is not live.

## Requirements

- PHP 8.4
- Axolotl-PM API 5.0.0 through release 5.52.0

## Usage

Bundle this virion with your plugin. For a test plugin, see [`tests/KtpmplCfsTest`](tests/KtpmplCfsTest).

## Support

Report bugs and request features in the [GitHub issue tracker](https://github.com/thebigcrafter/ktpmpl-cfs/issues). You can also join the [KygekTeam Discord server](https://discord.gg/PykBfE2TZ9).
