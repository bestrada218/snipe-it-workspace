<?php

return [

    'does_not_exist' => 'El accesorio [:id] no existe.',
    'not_found' => 'Ese accesorio no fue encontrado.',
    'assoc_users' => 'Este accesorio actualmente tiene :count elemento(s) asignado(s) a usuarios. Por favor realice el ingreso de los accesorios y vuelva a intentar. ',

    'create' => [
        'error' => 'El accesorio no fue creado, por favor inténtelo de nuevo.',
        'success' => 'Accesorio creado correctamente.',
    ],

    'update' => [
        'error' => 'El accesorio no fue actualizado, por favor, inténtelo de nuevo',
        'success' => 'El accesorio fue actualizado con éxito.',
    ],

    'delete' => [
        'confirm' => '¿Está seguro de que desea eliminar este accesorio?',
        'error' => 'Hubo un problema eliminando el accesorio. Por favor, inténtelo de nuevo.',
        'success' => 'El accesorio ha sido borrado con éxito.',
        'bulk_success' => 'Accesorio eliminado con éxito.|:count accesorios eliminados correctamente.',
        'partial_success' => ':count accesorio se ha eliminado con éxito, pero otros no se han podido eliminar. Ver abajo para más detalles.|:count accesorios fueron eliminados con éxito, pero otros no pudieron ser eliminados. Ver abajo para más detalles.',
    ],

    'checkout' => [
        'error' => 'El accesorio no fue asignado, por favor vuelva a intentarlo',
        'success' => 'Accesorio asignado correctamente.',
        'unavailable' => 'El accesorio no está disponible para ser asignado. Compruebe la cantidad disponible',
        'user_does_not_exist' => 'Este usuario no es válido. Por favor, inténtelo de nuevo.',
        'checkout_qty' => [
            'lte' => 'En este momento solo existe un accesorio disponible de este tipo y está tratando de asignar :checkout_qty. Por favor, ajuste la cantidad asignada o el total de existencias de este accesorio e intente nuevamente.|Existen en total :number_currently_remaining accesorios disponibles y está tratando de asignar :checkout_qty. Por favor, ajuste la cantidad asignada o el total de existencias de este accesorio e intente nuevamente.',
        ],

    ],

    'checkin' => [
        'error' => 'El accesorio no fue recibido, por favor vuelva a intentarlo',
        'success' => 'El accesorio ha sido ingresado correctamente.',
        'user_does_not_exist' => 'Ese usuario no es válido. Por favor, inténtelo de nuevo.',
    ],

    'restore' => [
        'error' => 'El accesorio no se restauró, inténtelo de nuevo',
        'success' => 'Accesorio restaurado correctamente.',
    ],

    'bulk' => [
        'no_accessories_selected' => 'No se seleccionó ningún accesorio.',
        'no_action_selected' => 'Elija una acción en el menú desplegable.',
        'no_fields_updated' => 'Ningún cambio fue cambiado, así que nada se actualizó.',
        'skipped_unauthorized' => 'Se omitieron :count accesorio(s) porque no tiene permiso para actualizarlos.',

        'update' => [
            'success' => 'Se actualizó :count accesorio.|Se actualizaron :count accesorios.',
            'none_updated' => 'No se pudo actualizar el accesorio seleccionado. Vea los errores de abajo.|No se pudo actualizar ninguno de los accesorios seleccionados. Vea los errores de abajo.',
        ],

        'restore' => [
            'success' => 'Se restauró :count accesorio.|Se restauraron :count accesorios.',
        ],

        'checkin_selected' => [
            'no_rows_selected' => 'No se seleccionó ningún accesorio asignado.',
            'success' => 'Se ingresó :count asignación de accesorio.|Se ingresaron :count asignaciones de accesorios.',
        ],

        'checkout' => [
            'nothing_selectable' => 'None of the selected accessories can be checked out. Archived accessories and accessories with no remaining stock are excluded.',
            'excluded_notice' => 'The following accessories were excluded from this checkout because they are archived or have no remaining stock:',
            'skipped_archived' => ':name was skipped because it is archived.',
            'skipped_unavailable' => ':name was skipped because no units are currently available.',
            'skipped_company_mismatch' => ':name was skipped because it belongs to a different company (:item_company) than the selected target.',
            'summary' => ':checked_out of :total accessories were checked out.',
        ],
    ],
];
