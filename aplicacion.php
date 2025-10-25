<?php
// --- INICIO: REFUERZO DE MANEJO DE ERRORES PHP ---
ini_set('display_errors', 0); // Crucial: Desactiva la salida HTML de errores
// ... (resto del manejador de errores) ...
// --- FIN: REFUERZO DE MANEJO DE ERRORES PHP ---

header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Headers: Content-Type");
header('Content-Type: application/json');

// ... (resto del código) ...
dsn
// La función principal que ejecuta la lógica
function main() {
    // --- 1. CONFIGURACIÓN Y CONEXIÓN A LA BASE DE DATOS (PDO) ---
    $host = 'localhost'
    $db   = 'inventario_entrega';
    $user = 'root';
    $pass = ''; 
    $charset = 'utf8mb4';
    $dsn = "mysql:host=$host;port=3307;dbname=$db;charset=$charset";

    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    try {
        $pdo = new PDO($dsn, $user, $pass, $options);
    } catch (\PDOException $e) {
        http_response_code(500);
        echo json_encode(['status' => 'error', 'message' => 'Error de conexión a la base de datos: ' . $e->getMessage()]);
        exit;
    }

    // --- 2. LECTURA Y LÓGICA DE PROCESAMIENTO ---
    $raw_input = file_get_contents('php://input');
    $data = json_decode($raw_input, true);

    // Validar que la entrada JSON sea correcta
    if (json_last_error() !== JSON_ERROR_NONE) {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => 'Error en la sintaxis del JSON de entrada.']);
        exit;
    }

    $action = $data['action'] ?? '';

    if ($action === 'request_order') {
        handleRequestOrder($pdo, $data['qr_code'] ?? null);
    } elseif ($action === 'mark_delivered') {
        handleMarkDelivered($pdo, $data['carrito_id'] ?? null);
    } else {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => 'Acción no válida o faltante.']);
    }

}

// --- 3. FUNCIONES DE LÓGICA DE NEGOCIO ---

function handleRequestOrder(PDO $pdo, $qrCode) {
    if (!$qrCode) {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => 'Código QR faltante.']);
        return;
    }

    // 1. Verificar el pedido (y productos faltantes)
    $stmt = $pdo->prepare("SELECT p.pedido_id, p.estado_pedido, dp.producto_nombre 
                            FROM pedidos p 
                            JOIN detalle_pedido dp ON p.pedido_id = dp.pedido_id 
                            WHERE p.codigo_qr = ? AND p.estado_pedido = 'Faltantes'");
    $stmt->execute([$qrCode]);
    $orderData = $stmt->fetchAll();

    if (empty($orderData)) {
        echo json_encode(['status' => 'error', 'message' => 'El QR no corresponde a un pedido pendiente de faltantes.']);
        return;
    }
    
    // Extraer solo los nombres de los productos para la respuesta
    $faltantes = array_column($orderData, 'producto_nombre');
    $pedidoId = $orderData[0]['pedido_id'];

    // 2. Buscar un carrito 'Limpio' disponible
    $stmt = $pdo->query("SELECT carrito_id FROM carritos WHERE estado = 'Limpio' LIMIT 1");
    $availableCarrito = $stmt->fetch();

    if (!$availableCarrito) {
        echo json_encode(['status' => 'error', 'message' => 'No hay carritos "Limpio" disponibles para la entrega.']);
        return;
    }
    
    $carritoId = $availableCarrito['carrito_id'];

    try {
        $pdo->beginTransaction();

        // 3. Asignar carrito: Actualizar el estado del carrito a 'Lleno'
        $stmt = $pdo->prepare("UPDATE carritos SET estado = 'Lleno' WHERE carrito_id = ?");
        $stmt->execute([$carritoId]);
        
        // 4. Asignar pedido: Actualizar el estado del pedido y asignarle el carrito
        $stmt = $pdo->prepare("UPDATE pedidos SET estado_pedido = 'Lleno', carrito_asignado_id = ? WHERE pedido_id = ?");
        $stmt->execute([$carritoId, $pedidoId]);

        $pdo->commit();

        echo json_encode([
            'status' => 'success',
            'message' => 'Pedido procesado, carrito asignado y listo para entrega.',
            'carrito_id' => $carritoId,
            'products' => $faltantes
        ]);

    } catch (Exception $e) {
        $pdo->rollBack();
        http_response_code(500);
        echo json_encode(['status' => 'error', 'message' => 'Error al procesar la asignación: ' . $e->getMessage()]);
    }
}

function handleMarkDelivered(PDO $pdo, $carritoId) {
    if (!$carritoId) {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => 'ID de carrito faltante.']);
        return;
    }

    // Opcional: El frontend podría enviar el estado final (Sucio, Dañado, Limpio)
    $finalStatus = 'Limpio'; 
    
    try {
        $pdo->beginTransaction();

        // 1. Obtener el ID del pedido asociado al carrito
        $stmt = $pdo->prepare("SELECT pedido_id FROM pedidos WHERE carrito_asignado_id = ? AND estado_pedido = 'Lleno'");
        $stmt->execute([$carritoId]);
        $pedido = $stmt->fetch();
        
        if (!$pedido) {
            throw new Exception("El carrito no está en estado 'Lleno' o no tiene un pedido asignado.");
        }
        $pedidoId = $pedido['pedido_id'];

        // 2. Marcar el pedido como 'Entregado'
        $stmt = $pdo->prepare("UPDATE pedidos SET estado_pedido = 'Entregado', carrito_asignado_id = NULL WHERE pedido_id = ?");
        $stmt->execute([$pedidoId]);

        // 3. Marcar el carrito como disponible (ej. 'Limpio')
        $stmt = $pdo->prepare("UPDATE carritos SET estado = ?, ubicacion = 'Almacén 1' WHERE carrito_id = ?");
        $stmt->execute([$finalStatus, $carritoId]);

        $pdo->commit();

        echo json_encode([
            'status' => 'success',
            'message' => "Carrito $carritoId marcado como Entregado y devuelto a estado '$finalStatus'.",
            'new_carrito_status' => $finalStatus
        ]);

    } catch (Exception $e) {
        $pdo->rollBack();
        http_response_code(500);
        echo json_encode(['status' => 'error', 'message' => 'Error al marcar la entrega: ' . $e->getMessage()]);
    }
}

// ✅ Ejecutar el script principal al final
main();
?>