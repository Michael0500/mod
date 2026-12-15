<?php

namespace app\controllers;

use app\models\NostroEntry;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Yii;
use yii\filters\VerbFilter;
use yii\web\BadRequestHttpException;
use yii\web\ForbiddenHttpException;
use yii\web\Response;

/** Формирует XLSX из снимка интерфейса и догружает выбранные записи текущей компании. */
class TableExportController extends BaseController
{
    private const TITLES = [
        'entries' => 'Выверка',
        'balances' => 'Балансы',
        'balance-archive' => 'Архив балансов',
    ];

    public function behaviors()
    {
        $behaviors = parent::behaviors();
        $behaviors['verbs'] = [
            'class' => VerbFilter::class,
            'actions' => ['excel' => ['POST'], 'selected-entries' => ['POST']],
        ];
        return $behaviors;
    }

    /** POST: данные отмеченных записей без пагинации, с сортировкой списка выверки. */
    public function actionSelectedEntries(): array
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $user = Yii::$app->user->identity;
        if (!$user || !$user->company_id) {
            throw new ForbiddenHttpException('Компания не выбрана.');
        }
        $ids = Yii::$app->request->post('ids');
        if (!is_array($ids) || !$ids || count($ids) > 1048575) {
            throw new BadRequestHttpException('Выберите записи для выгрузки в Excel.');
        }
        foreach ($ids as $id) {
            if ((!is_int($id) && !is_string($id)) || filter_var($id, FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 1],
            ]) === false) {
                throw new BadRequestHttpException('Некорректный идентификатор выбранной записи.');
            }
        }
        $ids = array_values(array_unique(array_map('intval', $ids)));
        $sortable = ['id', 'ls', 'dc', 'amount', 'currency', 'value_date', 'post_date',
            'instruction_id', 'end_to_end_id', 'transaction_id', 'message_id', 'other_id',
            'comment', 'match_status', 'match_id', 'account_id'];
        $sorts = Yii::$app->request->post('sorts', []);
        $order = [];
        foreach (is_array($sorts) ? $sorts : [] as $sort) {
            $field = is_array($sort) ? ($sort['field'] ?? '') : '';
            if (in_array($field, $sortable, true) && !isset($order["ne.$field"])) {
                $order["ne.$field"] = strtolower((string)($sort['dir'] ?? 'asc')) === 'desc' ? SORT_DESC : SORT_ASC;
            }
        }
        if (!$order) $order = ['ne.value_date' => SORT_ASC, 'ne.amount' => SORT_ASC];
        if (!isset($order['ne.id'])) $order['ne.id'] = SORT_ASC;

        $rows = NostroEntry::find()->alias('ne')
            ->select(['ne.id', 'ne.account_id', 'ne.match_id', 'ne.ls', 'ne.dc', 'ne.amount',
                'ne.currency', 'ne.value_date', 'ne.post_date', 'ne.instruction_id',
                'ne.end_to_end_id', 'ne.transaction_id', 'ne.message_id', 'ne.other_id', 'ne.comment', 'ne.match_status',
                'a.name AS account_name', 'a.is_suspense AS account_is_suspense', 'ap.name AS pool_name'])
            ->leftJoin(['a' => 'accounts'], 'a.id = ne.account_id')
            ->leftJoin(['ap' => 'account_pools'], 'ap.id = a.pool_id')
            ->where(['ne.company_id' => (int)$user->company_id])
            // Один параметр массива позволяет выгружать больше 65535 отмеченных строк.
            ->andWhere('ne.id = ANY(CAST(:ids AS bigint[]))', [':ids' => '{' . implode(',', $ids) . '}'])
            ->orderBy($order)->asArray()->all();
        if (count($rows) !== count($ids)) {
            throw new BadRequestHttpException('Часть выбранных записей недоступна. Обновите таблицу и повторите выгрузку.');
        }
        return ['success' => true, 'data' => $rows];
    }

    /** POST со снимком таблицы; авторизация и CSRF остаются включены. */
    public function actionExcel()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $payload = Yii::$app->request->post();
        $spreadsheet = $this->createWorkbook($payload);
        $stream = fopen('php://temp', 'w+b');
        try {
            (new Xlsx($spreadsheet))->save($stream);
            rewind($stream);
            return Yii::$app->response->sendStreamAsFile(
                $stream,
                self::TITLES[$payload['kind']] . '.xlsx',
                ['mimeType' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']
            );
        } catch (\Throwable $e) {
            fclose($stream);
            throw $e;
        } finally {
            $spreadsheet->disconnectWorksheets();
        }
    }

    private function createWorkbook(array $payload): Spreadsheet
    {
        $kind = $payload['kind'] ?? null;
        $columns = $payload['columns'] ?? null;
        $rows = $payload['rows'] ?? null;
        if (!is_string($kind) || !isset(self::TITLES[$kind])
            || !is_array($columns) || count($columns) < 1 || count($columns) > 64
            || !is_array($rows) || count($rows) < 1 || count($rows) > 1048575) {
            throw new BadRequestHttpException('Некорректный снимок таблицы для выгрузки.');
        }
        $columns = array_values($columns);
        foreach ($columns as $column) {
            if (!is_array($column) || !isset($column['label'], $column['type'])
                || !is_string($column['label']) || trim($column['label']) === ''
                || mb_strlen($column['label']) > 255
                || !in_array($column['type'], ['text', 'decimal'], true)) {
                throw new BadRequestHttpException('Некорректный столбец для выгрузки.');
            }
        }
        foreach ($rows as $row) {
            if (!is_array($row) || count($row) !== count($columns)) {
                throw new BadRequestHttpException('Количество ячеек не совпадает с количеством столбцов.');
            }
            foreach ($row as $value) {
                if (!is_string($value) || mb_strlen($value) > 32767) {
                    throw new BadRequestHttpException('Некорректное значение ячейки для выгрузки.');
                }
            }
        }

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle(self::TITLES[$kind]);
        foreach ($columns as $index => $column) {
            $letter = Coordinate::stringFromColumnIndex($index + 1);
            $sheet->setCellValueExplicit($letter . '1', $column['label'], DataType::TYPE_STRING);
            $sheet->getColumnDimension($letter)->setWidth($column['type'] === 'decimal' ? 28 : 24);
        }
        $rowNumber = 2;
        foreach ($rows as $row) {
            foreach (array_values($row) as $index => $value) {
                $cell = $sheet->getCellByColumnAndRow($index + 1, $rowNumber);
                // Все идентификаторы и строки, начинающиеся с «=», остаются текстом.
                $cell->setValueExplicit($value, DataType::TYPE_STRING);
                if ($columns[$index]['type'] === 'decimal') {
                    $decimal = str_replace(',', '', $value);
                    if (preg_match('/^-?\d+(?:\.(\d{0,5}))?$/D', $decimal, $matches)) {
                        $scale = strlen($matches[1] ?? '');
                        $normalized = strpos($decimal, '.') === false ? $decimal : rtrim(rtrim($decimal, '0'), '.');
                        $digits = ltrim(str_replace(['-', '.'], '', $normalized), '0');
                        // Excel хранит лишь 15 значащих цифр: более длинные суммы сохраняем текстом.
                        if (strlen($digits) <= 15) {
                            $cell->setValueExplicit($normalized, DataType::TYPE_NUMERIC);
                            $cell->getStyle()->getNumberFormat()->setFormatCode('#,##0' . ($scale ? '.' . str_repeat('0', $scale) : ''));
                        }
                    }
                }
            }
            $rowNumber++;
        }
        $lastColumn = Coordinate::stringFromColumnIndex(count($columns));
        $sheet->getStyle('A1:' . $lastColumn . '1')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '4F46E5']],
        ]);
        $sheet->getStyle('A1:' . $lastColumn . ($rowNumber - 1))->getAlignment()->setWrapText(true);
        $sheet->freezePane('A2');
        $sheet->setAutoFilter('A1:' . $lastColumn . ($rowNumber - 1));
        return $spreadsheet;
    }
}
