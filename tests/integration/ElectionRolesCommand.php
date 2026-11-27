<?php
// SPDX-License-Identifier: GPL-2.0-or-later
/** Synthetic users for the isolated integration test only. */
class ElectionRolesCommand extends CConsoleCommand
{
    public function run($args)
    {
        $password = getenv('LCEP_READER_PASSWORD');
        $campaigns = $args === ['campaigns'];
        if (App()->db->tablePrefix !== 'ep_test_' || strlen((string) $password) < 20 || (!$campaigns && count($args) !== 2)) {
            throw new RuntimeException('This fixture requires the disposable test instance.');
        }
        $accounts = $campaigns ? ['campaignowner' => [], 'campaignmember' => [], 'campaignoutsider' => []] : ['firstreader' => [$args[0]], 'bothreader' => $args, 'fieldstaff' => [$args[0]],
            'committeestaff' => $args, 'committeefirst' => [$args[0]],
            'reportstaff' => $args, 'reportfirst' => [$args[0]]];
        if ($campaigns) {
            echo 'LCEP_TEST_SURVEYS=' . Survey::model()->count() . PHP_EOL;
        }
        foreach ($accounts as $login => $sids) {
            $uid = User::insertUser($login, $password, 'Synthetic Reader', 1, $login . '@example.invalid');
            if (!$uid) {
                throw new RuntimeException('Could not create the test reader.');
            }
            $grants = [['global', 0, 'auth_db']];
            $committee = in_array($login, ['committeestaff', 'committeefirst'], true);
            $reportOnly = in_array($login, ['reportstaff', 'reportfirst'], true);
            if ($committee || $login === 'campaignowner') {
                $grants[] = ['global', 0, 'lcep_planner'];
            }
            if ($reportOnly) {
                $grants[] = ['global', 0, 'lcep_committee_report'];
            }
            foreach ($sids as $sid) {
                $grants[] = ['survey', (int) $sid, ($committee || $reportOnly) ? 'survey' : 'responses'];
            }
            foreach ($grants as [$entity, $id, $name]) {
                $perm = new Permission();
                $perm->setAttributes(['uid' => $uid, 'entity' => $entity, 'entity_id' => $id, 'permission' => $name,
                    'create_p' => (int) (($login === 'fieldstaff' && $name === 'responses') || ($login === 'campaignowner' && $name === 'lcep_planner')),
                    'read_p' => (int) ($name === 'auth_db' || !in_array($login, ['campaignowner','fieldstaff'], true)),
                    'update_p' => (int) ($committee && $name === 'lcep_planner'), 'delete_p' => 0, 'import_p' => 0, 'export_p' => 0], false);
                if (!$perm->save()) {
                    throw new RuntimeException('Could not create test permissions.');
                }
            }
            if ($login === 'committeestaff') {
                echo 'LCEP_TEST_COMMITTEE_UID=' . (int)$uid . PHP_EOL;
            }
            if ($login === 'campaignoutsider') {
                echo 'LCEP_FIELD_RECIPIENT=' . (int)$uid . PHP_EOL;
            }
            if ($login === 'campaignmember') {
                echo 'LCEP_CAMPAIGN_MEMBER=' . (int)$uid . PHP_EOL;
            }
        }
    }
}
