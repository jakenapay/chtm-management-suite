<?php
/** Loads a reservation for its receipt. Customers may only open their own; locks (Pending) have no receipt. */
function hotel_receipt_or_redirect(array $user): array
{
    $stmt = db('hotel')->prepare(
        'SELECT r.*, u.name AS account_name, u.email, rm.room_number, rm.room_type, rm.price, s.name AS staff_name
         FROM reservations r JOIN users u ON r.guest_id = u.id JOIN rooms rm ON r.room_id = rm.id
         LEFT JOIN users s ON r.staff_id = s.id WHERE r.id = ?'
    );
    $stmt->execute([(int) ($_GET['id'] ?? 0)]);
    $data = $stmt->fetch();

    if (!$data || $data['status'] === 'Pending' || ($user['role'] === 'Customer' && (int) $data['guest_id'] !== $user['id'])) {
        flash('error', 'Reservation not found.');
        redirect('hotel/' . home_for('hotel', $user['role']));
    }
    $data['nights'] = (int) (new DateTime($data['check_in']))->diff(new DateTime($data['check_out']))->days;
    $data['guest_display'] = $data['guest_name'] ?: $data['account_name'];
    return $data;
}
