<?php

/*
 * Virion to easily implement common functionalities on KygekTeam PocketMine-MP plugins (e.g. config version check)
 * Copyright (C) 2021 KygekTeam
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 */

declare(strict_types=1);

namespace KygekTeam\KtpmplCfs\task;

use JsonException;
use pocketmine\scheduler\AsyncTask;
use pocketmine\Server;
use pocketmine\utils\Internet;

/**
 * This class contains code from UpdateNotifyTask class in UpdateNotifier virion.
 * All credits go to Ifera.
 * Original code: https://github.com/Ifera/UpdateNotifier/blob/master/src/JackMD/UpdateNotifier/task/UpdateNotifyTask.php
 *
 * @phpstan-type ArchiveRelease array{version: string, url: string, api: string}
 * @phpstan-type ArchiveSnapshot array{fetched_at: int, snapshot_id: string, captured_at: string, plugins: array<string, ArchiveRelease>}
 */
class UpdateNotifyTask extends AsyncTask {

    private const ARCHIVE_API_BASE_URL = "https://poggit-archive.github.io/data/api/v1";
    private const CACHE_TTL_SECONDS = 3600;

    private string $pluginName;
    private string $pluginVersion;
    private string $cacheFile;
    private ?string $archiveError = null;

    public function __construct(string $pluginName, string $pluginVersion, string $cacheFile) {
        $this->pluginName = $pluginName;
        $this->pluginVersion = $pluginVersion;
        $this->cacheFile = $cacheFile;
    }

    public function onRun() : void {
        $snapshot = $this->loadSnapshot();
        if ($snapshot === null) {
            $this->setResult([
                "error" => $this->archiveError ?? "Unable to load the Poggit Archive snapshot",
                "version" => null,
                "url" => null,
                "api" => null,
                "captured_at" => null
            ]);
            return;
        }

        $latest = $snapshot["plugins"][strtolower(trim($this->pluginName))] ?? null;
        if ($latest === null || version_compare($latest["version"], $this->pluginVersion, "<=")) {
            $this->setResult([
                "error" => null,
                "version" => null,
                "url" => null,
                "api" => null,
                "captured_at" => $snapshot["captured_at"]
            ]);
            return;
        }

        $this->setResult([
            "error" => null,
            "version" => $latest["version"],
            "url" => $latest["url"],
            "api" => $latest["api"],
            "captured_at" => $snapshot["captured_at"]
        ]);
    }

    public function onCompletion() : void {
        $plugin = Server::getInstance()->getPluginManager()->getPlugin($this->pluginName);
        if ($plugin === null) {
            return;
        }

        $result = $this->getResult();
        if (!is_array($result)) {
            $plugin->getLogger()->error("Poggit Archive update check error: Invalid task result");
            return;
        }

        $error = $result["error"] ?? null;
        if (is_string($error) && $error !== "") {
            $plugin->getLogger()->error("Poggit Archive update check error: " . $error);
            return;
        }

        $version = $result["version"] ?? null;
        $url = $result["url"] ?? null;
        $api = $result["api"] ?? null;
        $capturedAt = $result["captured_at"] ?? null;
        if (!is_string($version) || !is_string($url) || !is_string($api) || !is_string($capturedAt)) {
            return;
        }

        $plugin->getLogger()->notice(sprintf(
            "Version %s appears in the Poggit Archive snapshot captured at %s (API %s). Archive details: %s",
            $version,
            $capturedAt,
            $api,
            $url
        ));
    }

    /**
     * @return ArchiveSnapshot|null
     */
    private function loadSnapshot() : ?array {
        $cached = $this->readCache();
        if ($cached !== null && $this->isCacheFresh($cached)) {
            return $cached;
        }

        $cacheDirectory = dirname($this->cacheFile);
        if (!is_dir($cacheDirectory) && !@mkdir($cacheDirectory, 0777, true) && !is_dir($cacheDirectory)) {
            return $this->fetchSnapshot() ?? $cached;
        }

        $lock = @fopen($this->cacheFile . ".lock", "c");
        if ($lock === false) {
            return $this->fetchSnapshot() ?? $cached;
        }

        if (!flock($lock, LOCK_EX)) {
            fclose($lock);
            return $this->fetchSnapshot() ?? $cached;
        }

        try {
            $cached = $this->readCache();
            if ($cached !== null && $this->isCacheFresh($cached)) {
                return $cached;
            }

            $snapshot = $this->fetchSnapshot();
            if ($snapshot !== null) {
                $this->writeCache($snapshot);
                return $snapshot;
            }

            return $cached;
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /**
     * @param ArchiveSnapshot $snapshot
     */
    private function isCacheFresh(array $snapshot) : bool {
        return time() - $snapshot["fetched_at"] < self::CACHE_TTL_SECONDS;
    }

    /**
     * @return ArchiveSnapshot|null
     */
    private function readCache() : ?array {
        $contents = @file_get_contents($this->cacheFile);
        if (!is_string($contents)) {
            return null;
        }

        try {
            $decoded = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }

        if (!is_array($decoded)
            || !is_int($decoded["fetched_at"] ?? null)
            || !is_string($decoded["snapshot_id"] ?? null)
            || !is_string($decoded["captured_at"] ?? null)
            || !is_array($decoded["plugins"] ?? null)) {
            return null;
        }

        $plugins = [];
        foreach ($decoded["plugins"] as $name => $release) {
            if (!is_string($name)
                || !is_array($release)
                || !is_string($release["version"] ?? null)
                || !is_string($release["url"] ?? null)
                || !is_string($release["api"] ?? null)) {
                continue;
            }

            $plugins[$name] = [
                "version" => $release["version"],
                "url" => $release["url"],
                "api" => $release["api"]
            ];
        }

        return [
            "fetched_at" => $decoded["fetched_at"],
            "snapshot_id" => $decoded["snapshot_id"],
            "captured_at" => $decoded["captured_at"],
            "plugins" => $plugins
        ];
    }

    /**
     * @return ArchiveSnapshot|null
     */
    private function fetchSnapshot() : ?array {
        $error = null;
        $pointerResponse = Internet::getURL(self::ARCHIVE_API_BASE_URL . "/current.json", 30, ["Accept: application/json"], $error);
        if ($pointerResponse === null) {
            $this->archiveError = $error ?? "Unable to request the Poggit Archive snapshot index";
            return null;
        }
        if ($pointerResponse->getCode() !== 200) {
            $this->archiveError = "Snapshot index returned HTTP " . $pointerResponse->getCode();
            return null;
        }

        try {
            $pointer = json_decode($pointerResponse->getBody(), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            $this->archiveError = "Invalid snapshot index JSON: " . $exception->getMessage();
            return null;
        }

        if (!is_array($pointer)
            || !is_string($pointer["snapshot_id"] ?? null)
            || !is_string($pointer["captured_at"] ?? null)) {
            $this->archiveError = "Snapshot index is missing required metadata";
            return null;
        }

        $releaseResponse = Internet::getURL(self::ARCHIVE_API_BASE_URL . "/releases.json", 60, ["Accept: application/json"], $error);
        if ($releaseResponse === null) {
            $this->archiveError = $error ?? "Unable to request archived plugin releases";
            return null;
        }
        if ($releaseResponse->getCode() !== 200) {
            $this->archiveError = "Archived releases returned HTTP " . $releaseResponse->getCode();
            return null;
        }

        try {
            $releases = json_decode($releaseResponse->getBody(), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            $this->archiveError = "Invalid archived releases JSON: " . $exception->getMessage();
            return null;
        }
        if (!is_array($releases) || !array_is_list($releases)) {
            $this->archiveError = "Archived releases response is not a list";
            return null;
        }

        $plugins = [];
        foreach ($releases as $release) {
            if (!is_array($release)
                || !is_string($release["name"] ?? null)
                || !is_string($release["version"] ?? null)
                || ($release["is_pre_release"] ?? false) === true) {
                continue;
            }

            $projectId = self::positiveInteger($release["project_id"] ?? null);
            $releaseId = self::positiveInteger($release["id"] ?? null);
            if ($projectId === null || $releaseId === null) {
                continue;
            }

            $slug = trim((string) preg_replace("/[^a-z0-9]+/", "-", strtolower($release["name"])), "-");
            if ($slug === "") {
                continue;
            }

            $record = [
                "version" => $release["version"],
                "url" => "https://poggit-archive.github.io/plugins/" . $projectId . "-" . $slug . "/" . $releaseId . "/",
                "api" => self::formatApiRanges($release["api"] ?? null)
            ];
            $names = [strtolower(trim($release["name"]))];
            $projectName = $release["project_name"] ?? null;
            if (is_string($projectName)) {
                $names[] = strtolower(trim($projectName));
            }

            foreach (array_unique($names) as $name) {
                if ($name === "") {
                    continue;
                }
                $existing = $plugins[$name] ?? null;
                if ($existing === null || version_compare($record["version"], $existing["version"], ">")) {
                    $plugins[$name] = $record;
                }
            }
        }

        return [
            "fetched_at" => time(),
            "snapshot_id" => $pointer["snapshot_id"],
            "captured_at" => $pointer["captured_at"],
            "plugins" => $plugins
        ];
    }

    /**
     * @param mixed $value
     */
    private static function positiveInteger(mixed $value) : ?int {
        if (is_int($value)) {
            return $value > 0 ? $value : null;
        }
        if (!is_string($value) || !ctype_digit($value)) {
            return null;
        }

        $integer = (int) $value;
        return $integer > 0 ? $integer : null;
    }

    /**
     * @param mixed $rawRanges
     */
    private static function formatApiRanges(mixed $rawRanges) : string {
        if (!is_array($rawRanges)) {
            return "API not recorded";
        }

        $formatted = [];
        foreach ($rawRanges as $range) {
            if (!is_array($range)) {
                continue;
            }
            $from = $range["from"] ?? null;
            $to = $range["to"] ?? null;
            if (!is_string($from) || !is_string($to) || ($from === "" && $to === "")) {
                continue;
            }

            if ($from === "") {
                $formatted[] = "up to " . $to;
            } elseif ($to === "") {
                $formatted[] = $from . " and later";
            } elseif ($from === $to) {
                $formatted[] = $from;
            } else {
                $formatted[] = $from . " to " . $to;
            }
        }

        return $formatted === [] ? "API not recorded" : implode(", ", $formatted);
    }

    /**
     * @param ArchiveSnapshot $snapshot
     */
    private function writeCache(array $snapshot) : void {
        try {
            $contents = json_encode($snapshot, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        } catch (JsonException) {
            return;
        }

        @file_put_contents($this->cacheFile, $contents, LOCK_EX);
    }
}
