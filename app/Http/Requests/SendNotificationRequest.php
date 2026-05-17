<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * @OA\Schema(
 *   schema="SendNotificationRequest",
 *   required={"channel", "type", "message", "subscriber_ids"},
 *   @OA\Property(
 *     property="channel",
 *     type="string",
 *     enum={"sms","email"},
 *     example="sms",
 *     description="Канал доставки"
 *   ),
 *   @OA\Property(
 *     property="type",
 *     type="string",
 *     enum={"transactional","marketing"},
 *     example="transactional",
 *     description="Тип сообщения. Transactional получает высший приоритет в очереди."
 *   ),
 *   @OA\Property(
 *     property="message",
 *     type="string",
 *     example="Ваш код доступа: 482910",
 *     description="Текст сообщения (до 1600 символов)"
 *   ),
 *   @OA\Property(
 *     property="subscriber_ids",
 *     type="array",
 *     minItems=1,
 *     maxItems=10000,
 *     @OA\Items(type="string", example="user-42"),
 *     description="Массив идентификаторов получателей"
 *   ),
 * )
 */
class SendNotificationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'channel'          => ['required', 'string', 'in:sms,email'],
            'type'             => ['required', 'string', 'in:transactional,marketing'],
            'message'          => ['required', 'string', 'max:1600'],
            'subscriber_ids'   => ['required', 'array', 'min:1', 'max:10000'],
            'subscriber_ids.*' => ['required', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'channel.required'        => 'Поле channel обязательно.',
            'channel.in'              => 'Поле channel должно быть sms или email.',
            'type.required'           => 'Поле type обязательно.',
            'type.in'                 => 'Поле type должно быть transactional или marketing.',
            'message.required'        => 'Текст сообщения обязателен.',
            'message.max'             => 'Текст сообщения не должен превышать 1600 символов.',
            'subscriber_ids.required' => 'Список получателей обязателен.',
            'subscriber_ids.min'      => 'Список получателей должен содержать хотя бы одного подписчика.',
            'subscriber_ids.max'      => 'Список получателей не должен превышать 10 000 элементов.',
        ];
    }
}
