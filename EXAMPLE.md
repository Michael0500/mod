Отправьте XML в DORMANTS.PASPCHECK.REQ и одновременно ждите сообщения из DORMANTS.PASPCHECK.RSP и DORMANTS.PASPCHECK.ERROR. В примере обе очереди читаются через receiveAsync(), а poll() обслуживает их на одном соединении.

Если очереди общие, важно согласовать с сервисом идентификатор ответа. Пример предполагает, что сервис возвращает correlation-id запроса и в ответе, и в сообщении об ошибке. Чужое сообщение скрипт освобождает для повторной доставки. При нескольких параллельных клиентах это может привести к повторному получению чужих ответов. Для такого режима лучше использовать отдельные очереди на клиента или маршрутизацию на стороне брокера.

<?php

use Artemis\Connection;
use Artemis\ConnectionOptions;
use Artemis\Message;

function sendXml(string $xml): array
{
    $requestQueue = 'DORMANTS.PASPCHECK.REQ';
    $responseQueue = 'DORMANTS.PASPCHECK.RSP';
    $errorQueue = 'DORMANTS.PASPCHECK.ERROR';

    $connection = new Connection(5000, new ConnectionOptions([
        'tls' => true,
        'caFile' => '/etc/ssl/certs/intranet-ca.pem',
    ]));

    $connection->open(
        'vs1234.intranet',
        5671,
        getenv('AMQP_USER'),
        getenv('AMQP_PASSWORD')
    );

    try {
        $session = $connection->createSession();
        $sender = $session->createSender($requestQueue);
        $receivers = [
            $responseQueue => $session->createReceiver($responseQueue),
            $errorQueue => $session->createReceiver($errorQueue),
        ];

        $id = bin2hex(random_bytes(16));
        $request = (new Message($xml))
            ->setContentType('application/xml')
            ->setMessageId($id)
            ->setCorrelationId($id)
            ->setReplyTo($responseQueue);

        $sender->send($request);

        $deadline = hrtime(true) + 30_000_000_000;
        $pending = [];
        foreach ($receivers as $queue => $receiver) {
            $pending[$queue] = $receiver->receiveAsync(30000);
        }

        while (hrtime(true) < $deadline) {
            $connection->poll(100);

            foreach ($pending as $queue => $operation) {
                if (!$operation->isComplete()) {
                    continue;
                }

                $delivery = $operation->getResult();
                if ($delivery === null) {
                    unset($pending[$queue]);
                    continue;
                }

                $message = $delivery->getMessage();
                if ($message->getCorrelationId() !== $id) {
                    $delivery->release();
                    $remainingMs = (int) ceil(($deadline - hrtime(true)) / 1_000_000);
                    if ($remainingMs > 0) {
                        $pending[$queue] = $receivers[$queue]->receiveAsync($remainingMs);
                    } else {
                        unset($pending[$queue]);
                    }
                    continue;
                }

                $body = $message->getBody();
                $delivery->accept();
                $connection->poll(100);

                return [
                    'error' => $queue === $errorQueue,
                    'body' => $body,
                ];
            }
        }

        throw new RuntimeException("За 30 секунд ответ не получен. ID запроса — $id");
    } finally {
        $connection->close();
    }
}

$xml = '<?xml version="1.0" encoding="UTF-8"?><Request><Number>123456</Number></Request>';

try {
    $result = sendXml($xml);
    if ($result['error']) {
        fwrite(STDERR, "Ошибка сервиса\n" . $result['body'] . PHP_EOL);
        exit(1);
    }

    echo $result['body'], PHP_EOL;
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage() . PHP_EOL);
    exit(2);
}

Перед запуском задайте AMQP_USER и AMQP_PASSWORD, замените путь к сертификату и пример XML на данные вашего сервиса. Я выбрал AMQP 1.0 поверх TLS на порту 5671. Уточните у администратора фактический порт и режим подключения.

new Message($xml) передаёт UTF-8-текст как байты в секции AMQP DATA. Если сервис ожидает строку в секции AMQP_VALUE, замените new Message($xml) на (new Message())->setBodyValue($xml). При таймауте запрос уже мог быть обработан, поэтому перед повторной отправкой проверьте его статус по идентификатору.

Сверил методы с описанием API расширения (/D:/workspace/CLionProjects/php-artemis/artemis.stub.php:202) и тестом асинхронного обмена (/D:/workspace/CLionProjects/php-artemis/tests/115_async.phpt:15). На vs1234.intranet пример не запускал.