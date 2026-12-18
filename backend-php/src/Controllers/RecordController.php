<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Http\HttpException;
use App\Http\Request;
use App\Http\Response;
use App\Records\RecordRepository;

final class RecordController
{
    public function __construct(private readonly RecordRepository $records)
    {
    }

    public function index(Request $request): Response
    {
        $q = $request->query;
        $satisfaction = is_string($q['satisfaction'] ?? null) && $q['satisfaction'] !== '' ? $q['satisfaction'] : null;
        $class = is_string($q['class'] ?? null) && $q['class'] !== '' ? $q['class'] : null;

        return Response::json($this->records->paginate(
            (int) (is_numeric($q['limit'] ?? null) ? $q['limit'] : 20),
            (int) (is_numeric($q['offset'] ?? null) ? $q['offset'] : 0),
            $satisfaction,
            $class,
        ));
    }

    /** @param array<string, string> $params */
    public function show(Request $request, array $params): Response
    {
        $id = filter_var($params['id'] ?? '', FILTER_VALIDATE_INT);
        $record = $id === false ? null : $this->records->find($id);

        return $record === null
            ? throw new HttpException(404, 'Record not found')
            : Response::json($record);
    }
}
