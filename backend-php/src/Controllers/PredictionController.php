<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Http\HttpException;
use App\Http\Request;
use App\Http\Response;
use App\Ml\FeatureSchema;
use App\Ml\MlClient;
use App\Ml\MlUnavailableException;
use App\Records\RecordRepository;
use PDO;

/**
 * Orchestrates inference: validates input, forwards it to the Python ML
 * service, and stores the result in the signed-in user's prediction history.
 */
final class PredictionController
{
    public function __construct(
        private readonly MlClient $ml,
        private readonly PDO $db,
        private readonly AuthController $auth,
        private readonly RecordRepository $records,
    ) {
    }

    public function predict(Request $request): Response
    {
        $user = $this->auth->optionalUser($request);
        $data = $request->json() ?? throw new HttpException(400, 'Expected a JSON object body');

        $recordId = null;
        if (isset($data['record_id']) && count($data) === 1) {
            // Predict for a catalog record by id
            $recordId = filter_var($data['record_id'], FILTER_VALIDATE_INT);
            $record = $recordId === false ? null : $this->records->find($recordId);
            $data = $record['features'] ?? throw new HttpException(404, 'Record not found');
        } elseif (array_key_exists('record_id', $data)) {
            $recordId = filter_var($data['record_id'], FILTER_VALIDATE_INT) ?: null;
            unset($data['record_id']);
        }

        $errors = FeatureSchema::validate($data);
        if ($errors !== []) {
            throw new HttpException(422, 'Input schema mismatch', ['fields' => $errors]);
        }

        $result = $this->callMl('POST', '/predict', $data);
        if ($result['status'] !== 200) {
            return Response::json($result['body'], $result['status'] >= 500 ? 502 : $result['status']);
        }

        $body = $result['body'];
        $probabilities = is_array($body['probabilities'] ?? null) ? $body['probabilities'] : [];
        $satisfied = isset($probabilities[1]) && is_numeric($probabilities[1]) ? (float) $probabilities[1] : null;
        $body['satisfied_probability'] = $satisfied;
        $body['record_id'] = $recordId ?: null;
        $body['prediction_id'] = null;

        if ($user !== null) {
            $stmt = $this->db->prepare(
                'INSERT INTO predictions (user_id, record_id, input_json, prediction, label, satisfied_probability,
                 counterfactual_status, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $user['id'],
                $recordId ?: null,
                json_encode($data, JSON_PRESERVE_ZERO_FRACTION),
                is_numeric($body['prediction'] ?? null) ? (int) $body['prediction'] : 0,
                is_string($body['label'] ?? null) ? $body['label'] : null,
                $satisfied,
                is_string($body['counterfactual']['status'] ?? null) ? $body['counterfactual']['status'] : null,
                gmdate('c'),
            ]);
            $body['prediction_id'] = (int) $this->db->lastInsertId();
        }

        return Response::json($body);
    }

    public function history(Request $request): Response
    {
        $user = $this->auth->requireUser($request);
        $stmt = $this->db->prepare(
            'SELECT id, record_id, prediction, label, satisfied_probability, counterfactual_status, created_at
             FROM predictions WHERE user_id = ? ORDER BY id DESC LIMIT 50'
        );
        $stmt->execute([$user['id']]);
        $items = array_map(self::castRow(...), $stmt->fetchAll());

        return Response::json(['items' => $items, 'total' => count($items)]);
    }

    /** @param array<string, string> $params */
    public function show(Request $request, array $params): Response
    {
        $user = $this->auth->requireUser($request);
        $stmt = $this->db->prepare('SELECT * FROM predictions WHERE id = ? AND user_id = ?');
        $stmt->execute([(int) ($params['id'] ?? 0), $user['id']]);
        /** @var array<string, mixed>|false $row */
        $row = $stmt->fetch();
        if ($row === false) {
            throw new HttpException(404, 'Prediction not found');
        }
        $item = self::castRow($row);
        $item['input'] = json_decode((string) $row['input_json'], true);

        return Response::json($item);
    }

    public function insights(Request $request): Response
    {
        $result = $this->callMl('GET', '/insights');

        return Response::json($result['body'], $result['status']);
    }

    /** @return array{reachable: bool, detail: array<mixed>} */
    public function mlHealth(): array
    {
        try {
            $result = $this->ml->request('GET', '/health');

            return ['reachable' => $result['status'] === 200, 'detail' => $result['body']];
        } catch (MlUnavailableException) {
            return ['reachable' => false, 'detail' => []];
        }
    }

    /**
     * @param array<string, mixed>|null $payload
     * @return array{status: int, body: array<mixed>}
     */
    private function callMl(string $method, string $path, ?array $payload = null): array
    {
        try {
            return $this->ml->request($method, $path, $payload);
        } catch (MlUnavailableException) {
            throw new HttpException(502, 'ML service unavailable');
        }
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private static function castRow(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'record_id' => $row['record_id'] === null ? null : (int) $row['record_id'],
            'prediction' => (int) $row['prediction'],
            'label' => $row['label'],
            'satisfied_probability' => $row['satisfied_probability'] === null ? null : (float) $row['satisfied_probability'],
            'counterfactual_status' => $row['counterfactual_status'],
            'created_at' => $row['created_at'],
        ];
    }
}
