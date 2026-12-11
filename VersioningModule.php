<?php

namespace CCTC\VersioningModule;

use Exception;
use REDCap;
use ExternalModules\AbstractExternalModule;

class VersioningModule extends AbstractExternalModule {

    const PipingFilePath = APP_PATH_DOCROOT . "/Classes/Piping.php";
    // Versions before 1.2.0 inserted an `em-project-setting-value` case into core's
    // Piping.php, between these markers. REDCap core now provides that smart
    // variable itself, gated on the "pipeable" flag in config.json, so this module
    // no longer touches core. A leftover block must still be removed: PHP accepts
    // duplicate case labels and uses the first one, so an old block would bypass
    // the "pipeable" check. REDCap calls redcap_module_system_enable() on a version
    // change without calling the old version's disable hook, so both hooks clean up.
    const PipingMarkerStart = '//****** inserted by Versioning module ******';
    const PipingMarkerEnd   = '//****** end of insert ******';

    /** Regex matching any whole block an earlier version inserted, markers included. */
    private static function insertedBlockPattern(): string
    {
        return '#[ \t]*' . preg_quote(self::PipingMarkerStart, '#')
             . '.*?' . preg_quote(self::PipingMarkerEnd, '#') . '[ \t]*\R#s';
    }

    /** Strip every inserted block. Returns [contents, blocksRemoved]. */
    private static function stripInsertedBlocks(string $contents): array
    {
        $count = 0;
        $stripped = preg_replace(self::insertedBlockPattern(), '', $contents, -1, $count);
        if ($stripped === null) {
            throw new Exception('Failed to strip inserted code (preg_replace error)');
        }
        return [$stripped, $count];
    }

    /**
     * Remove any block an earlier version of this module inserted into a core file.
     * Never throws: a failure is logged and must not stop the module being enabled
     * or disabled. Returns true if the file is (now) free of inserted blocks.
     */
    function removeLegacyCodeFromFile(string $filePath): bool
    {
        try {
            if (!file_exists($filePath) || !is_readable($filePath)) {
                $this->log('Legacy piping cleanup: file not readable', ['file' => $filePath]);
                return false;
            }

            $contents = file_get_contents($filePath);
            if ($contents === false) {
                throw new Exception("Failed to read file: $filePath");
            }

            [$stripped, $blocksRemoved] = self::stripInsertedBlocks($contents);
            if ($blocksRemoved === 0) {
                return true;
            }

            if (!is_writable($filePath)) {
                throw new Exception("Found $blocksRemoved block(s) inserted by an earlier version, but the file is not writable");
            }

            if (file_put_contents($filePath, $stripped) === false) {
                throw new Exception("Failed to write file: $filePath");
            }

            $this->log('Legacy piping code removed', [
                'file' => $filePath,
                'blocks_removed' => $blocksRemoved
            ]);
            return true;

        } catch (\Throwable $e) {
            $this->log('Legacy piping cleanup failed', [
                'file' => $filePath,
                'error' => $e->getMessage()
            ]);
            return false;
        }
    }

    function redcap_module_system_enable($version): void
    {
        $this->log('Module system enable initiated', ['version' => $version]);
        $this->removeLegacyCodeFromFile(self::PipingFilePath);
    }

    function redcap_module_system_disable($version): void
    {
        $this->log('Module system disable initiated', ['version' => $version]);
        $this->removeLegacyCodeFromFile(self::PipingFilePath);
    }

    public function redcap_module_link_check_display($project_id, $link) {
        return $link;
    }

    public function validateSettings($settings): ?string
    {
        if (array_key_exists("current-project-version", $settings)) {
            if (!is_numeric($settings['current-project-version'])) {
                return "The current project version should be a number";
            }
        }

        if (array_key_exists("versioning-field-suffix", $settings)) {
            if (empty($settings['versioning-field-suffix'])) {
                return "Versioning Field Suffix should not be empty";
            }
        }
        return null;
    }

    // Add audit logging for version changes
    public function logVersionChange(int $oldVersion, int $newVersion): void
    {
        $this->log('Version updated', [
            'project_id' => $this->getProjectId(),
            'old_version' => $oldVersion,
            'new_version' => $newVersion,
            'updated_by' => defined('USERID') ? USERID : 'unknown',
            'updated_at' => date('Y-m-d H:i:s')
        ]);
    }

    function HideMarkAsMissingIcon($crfVerField): void
    {
        //if the form has mark as missing icons, need to prevent the user being able to
        //clear the value in the _crfver field
        // Escape field name for JavaScript
        $escapedField = htmlspecialchars($crfVerField, ENT_QUOTES, 'UTF-8');

        echo "<script type='text/javascript'>
                let markImage = document.querySelector('img.missingDataButton[fieldname=\"{$escapedField}\"]');
                if(markImage) {
                    markImage.style.display = 'none';
                }
            </script>";
    }

    /**
     * @throws Exception
     */
    public function redcap_data_entry_form($project_id, $record, $instrument, $event_id, $group_id, $repeat_instance): void
    {
        //if the form doesn't have a crf version field nothing happens
        //sets the version of the form if empty
        if (empty($project_id)) return;

        // Retrieve the mandatory fields for the external module from the configuration settings
        $crfVerFieldSuffix = $this->getProjectSetting("versioning-field-suffix");
        $curProjectVersion = $this->getProjectSetting("current-project-version");

        if (empty($crfVerFieldSuffix) || empty($curProjectVersion)) {
            echo "<script type='text/javascript'>
                    alert('Please ensure the mandatory fields in the Versioning External Module are configured.');
                </script>";
            return;
        }

        $fields = REDCap::getFieldNames($instrument);
        $crfVerFields = array_filter($fields, function($field) use ($crfVerFieldSuffix) {
            return str_ends_with($field, $crfVerFieldSuffix);
        });

        if (count($crfVerFields) == 1) {
            $crfVerField = reset($crfVerFields);

            $this->HideMarkAsMissingIcon($crfVerField);

            $setAsReadonly = $this->getProjectSetting("version-field-auto-set-as-readonly");
            if ($setAsReadonly) {
                $escapedField = htmlspecialchars($crfVerField, ENT_QUOTES, 'UTF-8');
                echo "<script type='text/javascript'>
document.querySelector('#' + '{$escapedField}' + '-tr').classList.add('@READONLY');
</script>
";
            }
        }
    }

    public function redcap_module_save_configuration($project_id): void
    {
        $this->auditConfigurationChange($project_id);
    }

    private function auditConfigurationChange($project_id): void
    {
        $config   = $this->getConfig();
        $isSystem = empty($project_id);
        $scope    = $isSystem ? 'system' : 'project';
        $keys     = $this->collectSettingKeys($config[$scope . '-settings'] ?? []);
        if (empty($keys)) return;

        $snapshotKey = 'audit-snapshot-' . $scope;
        $read  = fn($k)     => $isSystem ? $this->getSystemSetting($k)    : $this->getProjectSetting($k);
        $write = fn($k, $v) => $isSystem ? $this->setSystemSetting($k, $v) : $this->setProjectSetting($k, $v);

        $new = [];
        foreach ($keys as $k) $new[$k] = $this->normaliseSetting($read($k));

        $rawOld = $read($snapshotKey);
        $old = is_string($rawOld) ? json_decode($rawOld, true) : null;
        // First save has no prior snapshot: treat the baseline as empty so the
        // initial configuration's real values are still logged ((empty) -> value),
        // while settings left blank stay '' vs '' and produce no noise.
        if (!is_array($old)) $old = [];

        $changed = false;
        foreach ($keys as $k) {
            $before = $this->normaliseSetting($old[$k] ?? null);
            $after  = $new[$k];
            if ($before !== $after) {
                $changed = true;
                $this->log("Configuration changed ($scope)", [
                    'project_id' => $project_id,
                    'setting'    => $k,
                    'old_value'  => $before === '' ? '(empty)' : $before,
                    'new_value'  => $after  === '' ? '(empty)' : $after,
                ]);
            }
        }
        if ($changed) $write($snapshotKey, json_encode($new));
    }

    private function collectSettingKeys(array $settings): array
    {
        $keys = [];
        foreach ($settings as $s) {
            if (!isset($s['key'])) continue;
            if (($s['type'] ?? '') === 'descriptive') continue;
            $keys[] = $s['key'];
        }
        return $keys;
    }

    private function normaliseSetting($v): string
    {
        if ($v === null || $v === false) return '';
        if ($v === true) return '1';
        if (is_array($v)) {
            // A repeatable setting the admin never filled comes back as an array
            // of empty entries (e.g. [null]), not as null. Treat that as unset,
            // otherwise the first save logs a phantom "(empty) -> [null]" change
            // for every blank repeatable.
            foreach ($v as $entry) {
                $hasValue = is_array($entry) ? !empty($entry) : trim((string) ($entry ?? '')) !== '';
                if ($hasValue) return json_encode($v);
            }
            return '';
        }
        return trim((string) $v);
    }
}
