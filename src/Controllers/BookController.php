<?php
namespace App\Controllers;
use App\Validation\Validator;

use App\Repositories\BookRepository;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

final class BookController
{
    public function __construct(private BookRepository $books) {}

    public function index(Request $r, Response $s): Response
    {
        $p    = $r->getQueryParams();
        $rows = $this->books->all((string)($p['q'] ?? ''), (int)($p['limit'] ?? 0));
        return $this->json($s, ['count' => count($rows), 'data' => $rows]);
    }

    public function show(Request $r, Response $s, array $a): Response
    {
        $book = $this->books->find((int)$a['id']);
        return $book
            ? $this->json($s, $book)
            : $this->json($s, ['error' => 'not found'], 404);
    }

    public function create(Request $r, Response $s): Response
{
    $body   = (array)$r->getParsedBody();
    $errors = (new Validator())
        ->required('title', 'author', 'year')
        ->field('title',  Validator::nonEmptyString(200), 'title must be 1-200 chars')
        ->field('author', Validator::nonEmptyString(150), 'author must be 1-150 chars')
        ->field('year',   Validator::intRange(1000, (int)date('Y')), 'year must be 1000..now')
        ->field('genre',  Validator::nonEmptyString(80),  'genre must be ≤ 80 chars')
        ->validate($body);
    if ($errors) return $this->json($s, ['errors' => $errors], 400);

    $auth = (array)$r->getAttribute('auth', []);
    $id   = $this->books->create($body, (int)($auth['sub'] ?? 0));
    return $this->json($s, ['message' => 'Book created', 'data' => $this->books->find($id)], 201)
                ->withHeader('Location', '/api/books/' . $id);
}

public function update(Request $r, Response $s, array $a): Response
{
    $id   = (int)$a['id'];
    $book = $this->books->find($id);
    if (!$book) return $this->json($s, ['error' => 'not found'], 404);

    $auth    = (array)$r->getAttribute('auth', []);
    $isOwner = (int)$book['created_by'] === (int)($auth['sub'] ?? 0);
    $isAdmin = ($auth['role'] ?? 'member') === 'admin';
    if (!$isOwner && !$isAdmin) return $this->json($s, ['error' => 'Forbidden'], 403);

    $body   = (array)$r->getParsedBody();
    $errors = (new Validator())
        ->field('title',  Validator::nonEmptyString(200), 'title must be 1-200 chars')
        ->field('author', Validator::nonEmptyString(150), 'author must be 1-150 chars')
        ->field('year',   Validator::intRange(1000, (int)date('Y')), 'year must be 1000..now')
        ->field('genre',  Validator::nonEmptyString(80),  'genre must be ≤ 80 chars')
        ->validate($body, true);
    if ($errors) return $this->json($s, ['errors' => $errors], 400);

    $this->books->update($id, $body);
    return $this->json($s, ['message' => 'Book updated', 'data' => $this->books->find($id)]);
}

    public function delete(Request $r, Response $s, array $a): Response
{
    $auth = (array)$r->getAttribute('auth', []);
    if (($auth['role'] ?? 'member') !== 'admin') {
        return $this->json($s, ['error' => 'Admins only'], 403);
    }

    $deleted = $this->books->delete((int)$a['id']);
    return $deleted
        ? $this->json($s, ['message' => 'Book deleted'])
        : $this->json($s, ['error' => 'not found'], 404);
}

    private function validate(array $b, bool $requireAll): array
    {
        $errors = [];
        if ($requireAll || array_key_exists('title', $b))
            if (empty($b['title'])) $errors['title'] = 'Title is required';
        if ($requireAll || array_key_exists('author', $b))
            if (empty($b['author'])) $errors['author'] = 'Author is required';
        if ($requireAll || array_key_exists('year', $b))
            if (empty($b['year']) || !is_numeric($b['year'])) $errors['year'] = 'Valid year is required';
        return $errors;
    }

    private function json(Response $r, $data, int $code = 200): Response
{
    $r->getBody()->write(json_encode(
        $data,
        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE
        | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
    ));
    return $r->withHeader('Content-Type', 'application/json; charset=utf-8')->withStatus($code);
}
}