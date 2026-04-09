<?php

namespace App\Controller;

use App\DTO\NoteRequest;
use App\Entity\Note;
use App\Repository\NoteRepository;
use Doctrine\ORM\EntityManagerInterface;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Serializer\SerializerInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

#[OA\Tag(name: 'Notes')]
#[Route('/api/notes', name: 'api_notes_')]
class NoteController extends AbstractController
{
    public function __construct(
        private EntityManagerInterface $em,
        private NoteRepository $noteRepository,
        private SerializerInterface $serializer,
        private ValidatorInterface $validator
    ) {}

    /**
     * GET /api/notes - список всех заметок
     * Поддерживает параметры: ?search=текст&sort=createdAt&order=desc
     */
    #[OA\Get(
        path: '/api/notes',
        summary: 'Получить список всех заметок',
        parameters: [
            new OA\Parameter(
                name: 'search',
                in: 'query',
                description: 'Поиск по заголовку и содержимому',
                schema: new OA\Schema(type: 'string')
            ),
            new OA\Parameter(
                name: 'sort',
                in: 'query',
                description: 'Поле для сортировки',
                schema: new OA\Schema(type: 'string', enum: ['createdAt', 'title'])
            ),
            new OA\Parameter(
                name: 'order',
                in: 'query',
                description: 'Направление сортировки',
                schema: new OA\Schema(type: 'string', enum: ['asc', 'desc'])
            )
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Успешный ответ',
                content: new OA\JsonContent(
                    type: 'array',
                    items: new OA\Items(
                        properties: [
                            new OA\Property(property: 'id', type: 'integer'),
                            new OA\Property(property: 'title', type: 'string'),
                            new OA\Property(property: 'content', type: 'string'),
                            new OA\Property(property: 'createdAt', type: 'string', format: 'date-time')
                        ]
                    )
                )
            ),
            new OA\Response(response: 400, description: 'Ошибка запроса')
        ]
    )]
    #[Route('', name: 'list', methods: ['GET'])]
    public function list(Request $request): JsonResponse
    {
        $search = $request->query->get('search');
        $sort = $request->query->get('sort', 'createdAt');
        $order = $request->query->get('order', 'desc');

        $notes = $this->noteRepository->findBySearchAndSort($search, $sort, $order);

        return $this->json($notes, Response::HTTP_OK, [], ['groups' => 'note:read']);
    }

    /**
     * GET /api/notes/{id} - одна заметка
     */
    #[OA\Get(
        path: '/api/notes/{id}',
        summary: 'Получить одну заметку по ID',
        parameters: [
            new OA\Parameter(
                name: 'id',
                in: 'path',
                required: true,
                description: 'ID заметки',
                schema: new OA\Schema(type: 'integer')
            )
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Заметка найдена',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'id', type: 'integer'),
                        new OA\Property(property: 'title', type: 'string'),
                        new OA\Property(property: 'content', type: 'string'),
                        new OA\Property(property: 'createdAt', type: 'string', format: 'date-time')
                    ]
                )
            ),
            new OA\Response(response: 404, description: 'Заметка не найдена')
        ]
    )]
    #[Route('/{id}', name: 'show', methods: ['GET'])]
    public function show(int $id): JsonResponse
    {
        $note = $this->noteRepository->find($id);

        if (!$note) {
            return $this->json(['message' => 'Note not found'], Response::HTTP_NOT_FOUND);
        }

        return $this->json($note, Response::HTTP_OK, [], ['groups' => 'note:read']);
    }

    /**
     * POST /api/notes - создать заметку
     * Тело запроса: {"title": "Заголовок", "content": "Содержимое"}
     */
    #[OA\Post(
        path: '/api/notes',
        summary: 'Создать новую заметку',
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['title'],
                properties: [
                    new OA\Property(property: 'title', type: 'string', description: 'Заголовок заметки (обязательно)'),
                    new OA\Property(property: 'content', type: 'string', description: 'Содержимое заметки (опционально)')
                ]
            )
        ),
        responses: [
            new OA\Response(
                response: 201,
                description: 'Заметка создана',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'id', type: 'integer'),
                        new OA\Property(property: 'title', type: 'string'),
                        new OA\Property(property: 'content', type: 'string'),
                        new OA\Property(property: 'createdAt', type: 'string', format: 'date-time')
                    ]
                )
            ),
            new OA\Response(response: 400, description: 'Неверные данные (title не может быть пустым или неверный JSON)')
        ]
    )]
    #[Route('', name: 'create', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true);

        if (!$data) {
            return $this->json(['message' => 'Invalid JSON'], Response::HTTP_BAD_REQUEST);
        }

        // Валидация через DTO
        $noteRequest = new NoteRequest();
        $noteRequest->title = $data['title'] ?? '';
        $noteRequest->content = $data['content'] ?? null;

        $errors = $this->validator->validate($noteRequest);
        if (count($errors) > 0) {
            $errorMessages = [];
            foreach ($errors as $error) {
                $errorMessages[] = $error->getMessage();
            }
            return $this->json(['errors' => $errorMessages], Response::HTTP_BAD_REQUEST);
        }

        // Создание заметки
        $note = new Note();
        $note->setTitle($noteRequest->title);
        $note->setContent($noteRequest->content);

        $this->em->persist($note);
        $this->em->flush();

        return $this->json($note, Response::HTTP_CREATED, [], ['groups' => 'note:read']);
    }

    /**
     * PUT /api/notes/{id} - обновить заметку
     * Тело запроса: {"title": "Новый заголовок", "content": "Новое содержимое"}
     */
    #[OA\Put(
        path: '/api/notes/{id}',
        summary: 'Обновить существующую заметку',
        parameters: [
            new OA\Parameter(
                name: 'id',
                in: 'path',
                required: true,
                description: 'ID заметки',
                schema: new OA\Schema(type: 'integer')
            )
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['title'],
                properties: [
                    new OA\Property(property: 'title', type: 'string', description: 'Заголовок заметки (обязательно)'),
                    new OA\Property(property: 'content', type: 'string', description: 'Содержимое заметки (опционально)')
                ]
            )
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: 'Заметка обновлена',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'id', type: 'integer'),
                        new OA\Property(property: 'title', type: 'string'),
                        new OA\Property(property: 'content', type: 'string'),
                        new OA\Property(property: 'createdAt', type: 'string', format: 'date-time')
                    ]
                )
            ),
            new OA\Response(response: 404, description: 'Заметка не найдена'),
            new OA\Response(response: 400, description: 'Неверные данные')
        ]
    )]
    #[Route('/{id}', name: 'update', methods: ['PUT'])]
    public function update(int $id, Request $request): JsonResponse
    {
        $note = $this->noteRepository->find($id);

        if (!$note) {
            return $this->json(['message' => 'Note not found'], Response::HTTP_NOT_FOUND);
        }

        $data = json_decode($request->getContent(), true);

        if (!$data) {
            return $this->json(['message' => 'Invalid JSON'], Response::HTTP_BAD_REQUEST);
        }

        // Валидация через DTO
        $noteRequest = new NoteRequest();
        $noteRequest->title = $data['title'] ?? '';
        $noteRequest->content = $data['content'] ?? null;

        $errors = $this->validator->validate($noteRequest);
        if (count($errors) > 0) {
            $errorMessages = [];
            foreach ($errors as $error) {
                $errorMessages[] = $error->getMessage();
            }
            return $this->json(['errors' => $errorMessages], Response::HTTP_BAD_REQUEST);
        }

        // Обновление заметки
        $note->setTitle($noteRequest->title);
        $note->setContent($noteRequest->content);

        $this->em->flush();

        return $this->json($note, Response::HTTP_OK, [], ['groups' => 'note:read']);
    }

    /**
     * DELETE /api/notes/{id} - удалить заметку
     */
    #[OA\Delete(
        path: '/api/notes/{id}',
        summary: 'Удалить заметку',
        parameters: [
            new OA\Parameter(
                name: 'id',
                in: 'path',
                required: true,
                description: 'ID заметки',
                schema: new OA\Schema(type: 'integer')
            )
        ],
        responses: [
            new OA\Response(response: 204, description: 'Заметка удалена'),
            new OA\Response(response: 404, description: 'Заметка не найдена')
        ]
    )]
    #[Route('/{id}', name: 'delete', methods: ['DELETE'])]
    public function delete(int $id): JsonResponse
    {
        $note = $this->noteRepository->find($id);

        if (!$note) {
            return $this->json(['message' => 'Note not found'], Response::HTTP_NOT_FOUND);
        }

        $this->em->remove($note);
        $this->em->flush();

        return $this->json(null, Response::HTTP_NO_CONTENT);
    }
}