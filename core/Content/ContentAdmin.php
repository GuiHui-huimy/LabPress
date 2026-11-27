<?php
declare(strict_types=1);

namespace LabPress\Content;

use InvalidArgumentException;
use LabPress\Admin\Registry;
use LabPress\Guard;
use LabPress\Support\Logger;
use RuntimeException;

/**
 * Generic admin list/edit page for a content type.
 *
 * The page is registered through Admin\Registry, so it appears in the normal
 * admin menu and obeys the same permission check as plugin pages.
 */
final class ContentAdmin
{
    public static function register(ContentType $type): void
    {
        Registry::register(
            $type->adminPage(),
            $type->adminTitle(),
            static function () use ($type): void {
                self::render($type);
            },
            $type->adminPermission(),
            $type->adminPermission()
        );
    }

    public static function render(ContentType $type): void
    {
        if (!Guard::hasPermission($type->adminPermission())) {
            echo '<div class="card"><p class="p-4">' . e(__('no_permission', 'admin')) . '</p></div>';
            return;
        }

        $notice = '';
        $error = '';
        $editId = (int)($_GET['edit'] ?? 0);
        $page = max(1, (int)($_GET['page'] ?? 1));
        $search = trim((string)($_GET['search'] ?? ''));

        $action = (string)($_POST['content_action'] ?? '');
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && ($action === 'save' || $action === 'delete')) {
            if (!lp_csrf_verify((string)($_POST['csrf_token'] ?? ''))) {
                $error = __('content_csrf_invalid', 'admin');
            } elseif ($action === 'delete') {
                $deleteId = (int)($_POST['id'] ?? 0);
                if ($deleteId > 0) {
                    ContentRepository::delete($type->key(), $deleteId);
                    $notice = __('content_deleted', 'admin');
                }
                $editId = 0;
            } else {
                $editId = (int)($_POST['id'] ?? 0);
                $data = [];
                foreach ($type->editableFields() as $field) {
                    $meta = $type->field($field);
                    if (($meta['type'] ?? '') === 'boolean') {
                        $data[$field] = !empty($_POST['fields'][$field]);
                    } else {
                        $data[$field] = $_POST['fields'][$field] ?? '';
                    }
                }
                try {
                    if ($editId > 0) {
                        ContentRepository::update($type->key(), $editId, $data);
                        $notice = __('content_saved', 'admin');
                    } else {
                        $editId = ContentRepository::create($type->key(), $data);
                        $notice = __('content_saved', 'admin');
                    }
                } catch (InvalidArgumentException|RuntimeException $e) {
                    $error = $e->getMessage();
                } catch (\Throwable $e) {
                    Logger::exception($e, ['content_type' => $type->key()]);
                    $error = __('page_error', 'admin');
                }
            }
        }

        $row = null;
        if ($editId > 0) {
            $row = ContentRepository::find($type->key(), $editId, ['translate' => false]);
            if ($row === null) {
                $error = __('page_not_found', 'admin');
                $editId = 0;
            }
        }

        $list = ContentRepository::paginate($type->key(), [
            'page' => $page,
            'per_page' => 20,
            'search' => $search,
            'translate' => false,
        ]);
        $pageSlug = $type->adminPage();
        $baseUrl = '?view=' . rawurlencode($pageSlug);
        ?>
        <div class="card">
            <div class="card-header">
                <div>
                    <h3><?= e($type->adminTitle()) ?></h3>
                    <div class="card-sub"><?= e($type->table()) ?> · <?= e((string)$list['total']) ?> <?= e(__('content_items', 'admin')) ?></div>
                </div>
                <a class="btn btn-secondary" href="<?= e($baseUrl) ?>"><?= e(__('content_list', 'admin')) ?></a>
            </div>
            <div class="card-body">
                <?php if ($notice !== ''): ?>
                    <p class="p-3" style="color:var(--c-strong);"><?= e($notice) ?></p>
                <?php endif; ?>
                <?php if ($error !== ''): ?>
                    <p class="p-3" style="color:var(--c-wine);"><?= e($error) ?></p>
                <?php endif; ?>

                <form method="get" style="display:flex;gap:10px;padding:14px 18px;border-bottom:1px solid var(--c-line);">
                    <input type="hidden" name="view" value="<?= e($pageSlug) ?>">
                    <label>
                        <span class="field-label"><?= e(__('content_search', 'admin')) ?></span>
                        <input type="text" name="search" value="<?= e($search) ?>">
                    </label>
                    <button class="btn btn-secondary" type="submit" style="align-self:flex-end;"><?= e(__('trace_filter', 'admin')) ?></button>
                    <a class="btn btn-primary" href="<?= e($baseUrl . '&edit=0') ?>" style="align-self:flex-end;"><?= e(__('add', 'admin')) ?></a>
                </form>

                <table class="table table-sm">
                    <thead>
                    <tr>
                        <?php foreach ($type->listFields() as $field): ?>
                            <th><?= e((string)$type->field($field)['label']) ?></th>
                        <?php endforeach; ?>
                        <th></th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php if ($list['items'] === []): ?>
                        <tr><td colspan="<?= count($type->listFields()) + 1 ?>" class="text-muted"><?= e(__('trace_empty', 'admin')) ?></td></tr>
                    <?php endif; ?>
                    <?php foreach ($list['items'] as $item): ?>
                        <tr>
                            <?php foreach ($type->listFields() as $field): ?>
                                <td><?= e(self::displayValue($type, $field, $item[$field] ?? '')) ?></td>
                            <?php endforeach; ?>
                            <td><a class="btn btn-sm btn-secondary" href="<?= e($baseUrl . '&edit=' . (int)$item[$type->idField()]) ?>"><?= e(__('edit', 'admin')) ?></a></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>

                <?php if ($list['pages'] > 1): ?>
                    <div class="p-3" style="display:flex;gap:8px;align-items:center;">
                        <?php for ($i = 1; $i <= $list['pages']; $i++): ?>
                            <a class="btn btn-sm <?= $i === $list['page'] ? 'btn-primary' : 'btn-secondary' ?>"
                               href="<?= e($baseUrl . '&page=' . $i . '&search=' . rawurlencode($search)) ?>"><?= $i ?></a>
                        <?php endfor; ?>
                    </div>
                <?php endif; ?>

                <div style="border-top:1px solid var(--c-line);padding:18px;">
                    <h3 style="margin-bottom:14px;"><?= e($editId > 0 ? __('edit', 'admin') : __('add', 'admin')) ?></h3>
                    <form method="post" action="<?= e($baseUrl) ?>">
                        <input type="hidden" name="view" value="<?= e($pageSlug) ?>">
                        <input type="hidden" name="content_action" value="save">
                        <input type="hidden" name="csrf_token" value="<?= e(lp_csrf_token()) ?>">
                        <input type="hidden" name="id" value="<?= (int)$editId ?>">
                        <?php foreach ($type->editableFields() as $field): ?>
                            <?php $meta = $type->field($field); $value = $row[$field] ?? ''; ?>
                            <label style="display:block;margin-bottom:12px;">
                                <span class="field-label"><?= e((string)$meta['label']) ?><?= !empty($meta['required']) ? ' *' : '' ?></span>
                                <?php if (($meta['type'] ?? '') === 'textarea' || ($meta['type'] ?? '') === 'richtext'): ?>
                                    <textarea name="fields[<?= e($field) ?>]" rows="<?= ($meta['type'] ?? '') === 'richtext' ? 10 : 4 ?>" <?= !empty($meta['required']) ? 'required' : '' ?>><?= e((string)$value) ?></textarea>
                                <?php elseif (($meta['type'] ?? '') === 'boolean'): ?>
                                    <input type="checkbox" name="fields[<?= e($field) ?>]" value="1" <?= !empty($value) ? 'checked' : '' ?>>
                                <?php elseif (($meta['type'] ?? '') === 'select'): ?>
                                    <select name="fields[<?= e($field) ?>]">
                                        <?php foreach ((array)($meta['options'] ?? []) as $optionValue => $optionLabel): ?>
                                            <option value="<?= e((string)$optionValue) ?>" <?= (string)$value === (string)$optionValue ? 'selected' : '' ?>><?= e((string)$optionLabel) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                <?php else: ?>
                                    <input type="<?= e(self::inputType((string)($meta['type'] ?? 'text'))) ?>"
                                           name="fields[<?= e($field) ?>]"
                                           value="<?= e((string)$value) ?>"
                                           <?= !empty($meta['required']) ? 'required' : '' ?>
                                           <?= !empty($meta['maxlength']) ? 'maxlength="' . (int)$meta['maxlength'] . '"' : '' ?>
                                           <?= !empty($meta['placeholder']) ? 'placeholder="' . e((string)$meta['placeholder']) . '"' : '' ?>>
                                <?php endif; ?>
                            </label>
                        <?php endforeach; ?>
                        <button class="btn btn-primary" type="submit"><?= e(__('save', 'admin')) ?></button>
                    </form>
                    <?php if ($editId > 0): ?>
                        <form method="post" action="<?= e($baseUrl) ?>" style="margin-top:12px;">
                            <input type="hidden" name="view" value="<?= e($pageSlug) ?>">
                            <input type="hidden" name="content_action" value="delete">
                            <input type="hidden" name="csrf_token" value="<?= e(lp_csrf_token()) ?>">
                            <input type="hidden" name="id" value="<?= (int)$editId ?>">
                            <button class="btn btn-secondary" type="submit" onclick="return confirm('<?= e(__('content_delete_confirm', 'admin')) ?>');"><?= e(__('delete', 'admin')) ?></button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <?php
    }

    private static function inputType(string $type): string
    {
        return match ($type) {
            'number' => 'number',
            'date' => 'date',
            'url' => 'url',
            'email' => 'email',
            'color' => 'color',
            default => 'text',
        };
    }

    private static function displayValue(ContentType $type, string $field, mixed $value): string
    {
        $typeName = (string)($type->field($field)['type'] ?? 'text');
        if ($typeName === 'boolean') {
            return $value ? '1' : '0';
        }
        $text = (string)$value;
        if (mb_strlen($text) > 80) {
            $text = mb_substr($text, 0, 80) . '...';
        }
        return $text;
    }
}
