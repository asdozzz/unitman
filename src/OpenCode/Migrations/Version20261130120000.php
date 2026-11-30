<?php

declare(strict_types=1);

namespace App\OpenCode\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Contract: удаление легаси workspace-агрегата.
 *
 * Перед удалением остатки переносятся в `opencode_workspace_session*`
 * (идемпотентно, `on conflict do nothing`), затем workspace-строки удаляются из
 * общих таблиц unit-сессий и дропаются таблицы `opencode_workspace*`.
 *
 * Общие таблицы `opencode_session`, `opencode_turn`, `opencode_notification`,
 * `opencode_session_participant`, `opencode_session_unit`,
 * `opencode_session_running_turn` и `opencode_workspace_unit` остаются:
 * ими пользуются unit-сессии и новый workspace-агрегат.
 */
final class Version20261130120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'OpenCode: контракт — перенос остатков и удаление легаси workspace-агрегата';
    }

    public function up(Schema $schema): void
    {
        $workspaceIds = "select id from opencode_session where tip = 'workspace'";

        // 1. Сессии.
        $this->addSql(
            'insert into opencode_workspace_session (
                id, account_id, credential_id, name, branch, status, read_only,
                initial_prompt, initial_prompt_started_at, error_key, operation,
                operation_workflow_id, operation_attempts, next_attempt_at,
                external_session_id, archived_at, archive_reason, model,
                agent_mode_id, created_at, updated_at
             )
             select s.id, s.account_id, s.credential_id, s.title, w.branch, w.status,
                    w.read_only, w.initial_prompt, w.initial_prompt_started_at,
                    w.error_key, w.operation, w.operation_workflow_id,
                    w.operation_attempts, w.next_attempt_at, s.external_session_id,
                    s.archived_at, s.archive_reason, s.model, s.agent_mode_id,
                    s.created_at, s.updated_at
             from opencode_session s
             join opencode_workspace w on w.session_id = s.id
             where s.tip = \'workspace\'
             on conflict do nothing'
        );

        // 2. Проекты.
        $this->addSql(
            'insert into opencode_workspace_session_project (
                workspace_id, project_id, project_name, project_code, main_branch,
                branch, can_push, position_index, created_at
             )
             select p.session_id, p.project_id, p.project_name, p.project_code,
                    p.main_branch, p.branch, p.can_push, p.position_index, p.created_at
             from opencode_workspace_project p
             join opencode_session s on s.id = p.session_id
             where s.tip = \'workspace\'
             on conflict do nothing'
        );

        // 3. Ходы.
        $this->addSql(
            'insert into opencode_workspace_turn (
                id, workspace_id, seq, workflow_id, status, request_text,
                answers_json, result_json, error_key, model, agent_mode_id,
                agent_mode_name, author_account_id, credential_id,
                author_display_name, created_at, finished_at
             )
             select t.id, t.session_id, t.seq, t.workflow_id, t.status, t.request_text,
                    t.answers_json, t.result_json, t.error_key, t.model,
                    t.agent_mode_id, t.agent_mode_name, t.author_account_id,
                    t.credential_id, t.author_display_name, t.created_at, t.finished_at
             from opencode_turn t
             join opencode_session s on s.id = t.session_id
             where s.tip = \'workspace\'
             on conflict do nothing'
        );

        // 4. Участники.
        $this->addSql(
            'insert into opencode_workspace_participant (
                workspace_id, account_id, role, default_credential_id,
                default_model, invited_by, created_at, updated_at
             )
             select p.session_id, p.account_id, p.role, p.default_credential_id,
                    p.default_model, p.invited_by, p.created_at, p.updated_at
             from opencode_session_participant p
             join opencode_session s on s.id = p.session_id
             where s.tip = \'workspace\'
             on conflict do nothing'
        );

        // 5. Уведомления.
        $this->addSql(
            'insert into opencode_workspace_notification (
                id, account_id, workspace_id, turn_id, workspace_name, status,
                kind, created_at, read_at
             )
             select n.id, n.account_id, n.session_id, n.turn_id, n.session_title,
                    n.status, n.kind, n.created_at, n.read_at
             from opencode_notification n
             join opencode_session s on s.id = n.session_id
             where s.tip = \'workspace\'
             on conflict do nothing'
        );

        // 6. Pending-обновления.
        $this->addSql(
            'insert into opencode_workspace_pending_update (
                workspace_id, workflow_id, payload, created_at
             )
             select u.session_id, u.workflow_id, u.payload, u.created_at
             from opencode_workspace_update u
             join opencode_session s on s.id = u.session_id
             where s.tip = \'workspace\'
             on conflict do nothing'
        );

        // 7. Удаление workspace-строк из общих таблиц.
        $this->addSql("delete from opencode_session_running_turn where session_id in ($workspaceIds)");
        $this->addSql("delete from opencode_session_participant where session_id in ($workspaceIds)");
        $this->addSql("delete from opencode_notification where session_id in ($workspaceIds)");
        $this->addSql("delete from opencode_turn where session_id in ($workspaceIds)");
        $this->addSql("delete from opencode_session_unit where session_id in ($workspaceIds)");
        $this->addSql("delete from opencode_session where tip = 'workspace'");

        // 8. Удаление легаси-проекций.
        $this->addSql('drop table if exists opencode_workspace_update');
        $this->addSql('drop table if exists opencode_workspace_project');
        $this->addSql('drop table if exists opencode_workspace');
        $this->addSql('drop table if exists opencode_workspace_migration_journal');
        $this->addSql('drop index if exists opencode_workspace_name_uq');
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException(
            'Удаление легаси workspace-агрегата необратимо: данные перенесены в новый агрегат.'
        );
    }
}
