<?php

return [
    'does_not_exist' => 'La compañía no existe.',
    'deleted' => 'Compañía eliminada',
    'not_found' => 'Esa compañía no existe.',
    'assoc_users' => 'Esta compañía está asociada al menos a otro elemento (ubicación, persona, licencia, activo, etc.) y no se puede eliminar. Quite esa referencia a la compañía e inténtelo de nuevo.',
    'create' => [
        'error' => 'La compañía no fue creada, por favor, inténtelo de nuevo.',
        'success' => 'Compañía creada satisfactoriamente.',
    ],
    'update' => [
        'error' => 'La compañía no fue actualizada, por favor, inténtelo de nuevo',
        'success' => 'Compañía actualizada correctamente.',
    ],
    'delete' => [
        'confirm' => '¿Está seguro de que quiere eliminar esta compañía?',
        'error' => 'Hubo un problema eliminando la compañía. Por favor, inténtelo de nuevo.',
        'success' => 'La compañía fue eliminada correctamente.',
        'bulk_success' => 'Compañía eliminada exitosamente.|:count empresas se eliminaron correctamente.',
        'partial_success' => 'Compañía eliminada con éxito. Ver información adicional a continuación. | :count empresas fueron eliminadas correctamente. Ver información adicional a continuación.',
    ],
    'webhook_fields_require_superuser' => 'Solo un superadministrador puede cambiar los campos de webhook (:fields).',
];
