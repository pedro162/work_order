<?php

declare(strict_types=1);

namespace App\Application\Services;

use Illuminate\Support\Facades\Validator;

final class WorkOrderPayloadValidator
{
    public function validate(array $payload): array
    {
        $validator = Validator::make($payload, [
            'request_id' => 'required|string|max:100',
            'customer' => 'required|array:first_name,last_name,document'
                . ',optional_name,extra_document,birth_date,gender,type',
            'customer.first_name' => 'required|string|max:150',
            'customer.last_name' => 'sometimes|required|string|max:150',
            'customer.document' => 'sometimes|required|string|max:30',
            'customer.optional_name' => 'sometimes|required|string|max:150',
            'customer.extra_document' => 'sometimes|required|string|max:50',
            'customer.birth_date' => 'sometimes|required|date_format:Y-m-d',
            'customer.gender' => 'sometimes|required|string|max:30',
            'customer.type' => 'sometimes|required|string|max:30',
            'address' => 'required|array:zip_code,street,number,city,state,country,complement,neighborhood,type',
            'address.zip_code' => 'required|string|max:20',
            'address.street' => 'required|string|max:255',
            'address.number' => 'sometimes|required|string|max:20',
            'address.city' => 'required|string|max:150',
            'address.state' => 'required|string|max:100',
            'address.country' => 'sometimes|required|string|max:100',
            'address.complement' => 'sometimes|required|string|max:255',
            'address.neighborhood' => 'sometimes|required|string|max:150',
            'address.type' => 'sometimes|required|string|max:30',
            'work_order' => 'required|array:external_code,total_amount_cents,items,installments,notes',
            'work_order.external_code' => 'required|string|max:100',
            'work_order.notes' => 'sometimes|required|string|max:10000',
            'work_order.total_amount_cents' => 'required|integer|min:0|max:99999999999',
            'work_order.items' => 'required|array|min:1|max:100',
            'work_order.items.*' => 'required|array:service_name,external_code,quantity,unit_amount_cents',
            'work_order.items.*.service_name' => 'required|string|max:255',
            'work_order.items.*.external_code' => 'sometimes|required|string|max:100',
            'work_order.items.*.quantity' => 'required|integer|min:1|max:100000',
            'work_order.items.*.unit_amount_cents' => 'required|integer|min:0|max:99999999999',
            'work_order.installments' => 'required|array|min:1|max:100',
            'work_order.installments.*' => 'required|array:payment_method,amount_cents',
            'work_order.installments.*.payment_method' => 'required|string|max:50',
            'work_order.installments.*.amount_cents' => 'required|integer|min:0|max:99999999999',
        ]);

        if ($validator->fails()) {
            throw new WorkOrderCreationRejected(
                'INVALID_PAYLOAD',
                'Invalid fields: ' . implode(
                    ', ',
                    array_keys($validator->errors()->toArray())
                )
            );
        }

        $data = $validator->validated();
        $order = $data['work_order'];

        if (
            !array_is_list($order['items'])
            || !array_is_list($order['installments'])
            || !is_int($order['total_amount_cents'])
        ) {
            throw new WorkOrderCreationRejected(
                'INVALID_PAYLOAD',
                'Expected JSON arrays and integer cents.'
            );
        }

        $total = 0;

        foreach ($order['items'] as $item) {
            if (!is_int($item['quantity']) || !is_int($item['unit_amount_cents'])) {
                throw new WorkOrderCreationRejected(
                    'INVALID_PAYLOAD',
                    'Expected integer quantity and cents.'
                );
            }

            $line = $item['quantity'] * $item['unit_amount_cents'];

            if ($line > $order['total_amount_cents'] - $total) {
                throw new WorkOrderCreationRejected(
                    'INVALID_ITEMS_TOTAL',
                    'Item amounts do not match the order total.'
                );
            }

            $total += $line;
        }

        if ($total !== $order['total_amount_cents']) {
            throw new WorkOrderCreationRejected(
                'INVALID_ITEMS_TOTAL',
                'Item amounts do not match the order total.'
            );
        }

        $total = 0;

        foreach ($order['installments'] as $installment) {
            if (!is_int($installment['amount_cents'])) {
                throw new WorkOrderCreationRejected(
                    'INVALID_PAYLOAD',
                    'Expected integer installment cents.'
                );
            }

            $total += $installment['amount_cents'];
        }

        if ($total !== $order['total_amount_cents']) {
            throw new WorkOrderCreationRejected(
                'INVALID_INSTALLMENTS_TOTAL',
                'Installment amounts do not match the order total.'
            );
        }

        return $data;
    }
}
