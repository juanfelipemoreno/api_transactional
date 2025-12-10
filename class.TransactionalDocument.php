<?php

class TransactionalDocument
{
    public static function create($tableName, $db)
    {
        switch ($tableName) {
            case 'public.tb_guia_generada':            
            case 'almacen.inventory_outputs':
            case 'public.tb_expreso_generado':
            case 'public.tb_cta_por_cobrar':
                return new ElectronicInvoice($db,$tablename);
            
            case 'public.tb_comp_contable':
                return new DocumentoSoporte($db,$tablename);
            
            case 'public.tb_tiquete':
                return new DocumentoEquivalente($db,$tablename);
            
            default:
                throw new Exception("Tipo de documento no soportado: $tableName");
        }
    }
}

// ============================================================================
// 6. USO EJEMPLO
// ============================================================================

/*
// Ejemplo de uso en class.guia_generada.php

function crear($datos, $trc = false)
{
    $bd = new conector_bd();
    
    // Crear documento usando factory
    $document = TransactionalDocument::create('public.tb_guia_generada', $bd);
    
    // Procesar (valida, inserta, envía)
    $result = $document->process($datos);
    
    return $result;
}

// Ejemplo para factura
function crearFactura($datos)
{
    $bd = new conector_bd();
    $document = TransactionalDocument::create('almacen.inventory_outputs', $bd);
    return $document->process($datos);
}
*/

?>