import('./auth/logout.js')

    .catch(error => {

        console.error('Logout.js konnte nicht geladen werden:', error);

    });
import('./forms/field-filler.js')

    .catch(error => {

        console.error(

            'Field-Filler konnte nicht geladen werden:',

            error

        );

    });

document.addEventListener('DOMContentLoaded', function () {                            
                                                                                       
                                                                                       
    const navs = document.querySelectorAll(                                            
        'nav.main-nav#adminNav, nav.main-nav#memberNav'                                
    );                                                                                 
                                                                                                                                                                            
    navs.forEach(function (nav) {                                                      
                                                                                                                                                                             
        /*                                                                             
         * ---------------------------------------------------------                   
         * DROPDOWN ÖFFNEN / SCHLIESSEN                                                
         * Gleiches Prinzip wie LanguageSelector                                       
         * ---------------------------------------------------------                   
         */                                                                            
        nav.querySelectorAll('.nav-dropdown-toggle').forEach(function (button) {       
                                                                                       
                                                                                       
            button.addEventListener('click', function (event) {                        
                event.preventDefault();                                                
                event.stopPropagation();                                               
                                                                                       
                                                                                       
                const item = button.closest('.nav-item');                              
                                                                                       
                                                                                       
                if (!item) {                                                           
                    return;                                                            
                }                                                                      
                                                                                       
                                                                                       
                item.classList.toggle('open');                                         
                                                                                       
                                                                                       
                button.textContent =                                                   
                    item.classList.contains('open') ? '▾' : '▸';                       
                                                                                       
                                                                                       
                console.log(                                                           
                    'DROPDOWN DEBUG',                                                  
                    'Navigation:', nav.id,                                             
                    'Menüpunkt:',                                                      
                    item.querySelector(':scope > .nav-title')?.textContent,            
                    'Open:', item.classList.contains('open')                           
                );                                                                     
            });                                                                        
                                                                                       
                                                                                       
        });                                                                            
                                                                                       
                                                                                       
        /*                                                                             
         * Klick außerhalb der Navigation schließt alle Dropdowns                      
         */                                                                            
        document.addEventListener('mousedown', function (event) {                      
                                                                                       
                                                                                       
            if (!nav.contains(event.target)) {                                         
                                                                                       
                                                                                       
                nav.querySelectorAll('.nav-item.open').forEach(function (item) {       
                    item.classList.remove('open');                                     
                                                                                       
                                                                                       
                    const button = item.querySelector(                                 
                        ':scope > .nav-dropdown-toggle'                                
                    );                                                                 
                                                                                       
                                                                                       
                    if (button) {                                                      
                        button.textContent = '▸';                                      
                    }                                                                  
                });                                                                    
                                                                                       
                                                                                       
            }                                                                          
                                                                                       
                                                                                       
        });                                                                            
                                                                                       
                                                                                       
        nav.querySelectorAll('li[data-nav-uuid]').forEach(function (item) {            
                                                                                       
                                                                                       
            item.draggable = true;                                                     
                                                                                       
                                                                                       
            /*                                                                         
             * ---------------------------------------------------------               
             * DRAG START                                                              
             * ---------------------------------------------------------               
             */                                                                        
            item.addEventListener('dragstart', function (event) {                      
                event.stopPropagation();                                               
                                                                                       
                                                                                       
                item.classList.add('navigation-dragging');                             
                window.navigationDraggedItem = item;                                   
                                                                                       
                                                                                       
                console.log(                                                           
                    'DRAGSTART',                                                       
                    'item:',                                                           
                    item.dataset.navUuid,                                              
                    'event.target:',                                                   
                    event.target                                                       
                );                                                                     
            });                                                                        
                                                                                       
                                                                                       
            /*                                                                         
             * ---------------------------------------------------------               
             * DRAG END                                                                
             * ---------------------------------------------------------               
             */                                                                        
            item.addEventListener('dragend', function () {                             
                item.classList.remove('navigation-dragging');                          
            });                                                                        
                                                                                       
                                                                                       
            /*                                                                         
             * ---------------------------------------------------------               
             * DRAG OVER                                                               
             * ---------------------------------------------------------               
             */                                                                        
            item.addEventListener('dragover', function (event) {                       
                event.preventDefault();                                                
            });                                                                        
                                                                                       
                                                                                       
            /*                                                                         
             * ---------------------------------------------------------               
             * DROP                                                                    
             *                                                                         
             * Oberes Drittel  = davor                                                 
             * Mittleres Drittel = als Kind                                            
             * Unteres Drittel = danach                                                
             *                                                                         
             * Das Ziel kann IMMER als Parent verwendet werden,                        
             * auch wenn es bisher keine Kinder besitzt.                               
             * ---------------------------------------------------------               
             */                                                                        
            item.addEventListener('drop', function (event) {                           
                console.log(                                                           
                    'LI DROP',                                                         
                    'item:',                                                           
                    item.dataset.navUuid,                                              
                    'target:',                                                         
                    event.target                                                       
                );                                                                     
                                                                                       
                                                                                       
                event.preventDefault();                                                
                                                                                       
                                                                                       
                const dragged = nav.querySelector(                                     
                    'li.navigation-dragging'                                           
                );                                                                     
                                                                                       
                                                                                       
                if (!dragged || dragged === item) {                                    
                    return;                                                            
                }                                                                      
                                                                                       
                                                                                       
                /*                                                                     
                 * Ein Element darf niemals unter eines seiner                         
                 * eigenen Kinder verschoben werden.                                   
                 */                                                                    
                if (dragged.contains(item)) {                                          
                    return;                                                            
                }                                                                      
                                                                                       
                                                                                       
                const rect = item.getBoundingClientRect();                             
                const relativeY = event.clientY - rect.top;                            
                const ratio = rect.height > 0                                          
                    ? relativeY / rect.height                                          
                    : 0.5;                                                             
                                                                                       
                                                                                       
                const navUuid = dragged.dataset.navUuid;                               
                                                                                       
                                                                                       
                /*                                                                     
                 * Hauptmenüpunkte beim Sortieren auf derselben                        
                 * Ebene halten. Das mittlere Drittel darf bei                         
                 * Hauptmenüpunkten keine Unterebene erzeugen.                         
                 */                                                                    
                const draggedParent = dragged.parentElement                            
                    ? dragged.parentElement.closest('li[data-nav-uuid]')               
                    : null;                                                            
                                                                                       
                                                                                       
                const targetParent = item.parentElement                                
                    ? item.parentElement.closest('li[data-nav-uuid]')                  
                    : null;                                                            
                                                                                       
                                                                                       
                const sameParent =                                                     
                    (draggedParent ? draggedParent.dataset.navUuid : null) ===         
                    (targetParent ? targetParent.dataset.navUuid : null);              
                                                                                       
                                                                                       
                if (!navUuid) {                                                        
                    alert('Navigation UUID fehlt.');                                   
                    window.location.reload();                                          
                    return;                                                            
                }                                                                      
                                                                                       
                                                                                       
                let newParentId = null;                                                
                let targetList = null;                                                 
                                                                                       
                                                                                       
                /*                                                                     
                 * -----------------------------------------------------               
                 * 1. VOR DAS ZIEL                                                     
                 * -----------------------------------------------------               
                 */                                                                    
                if (ratio < 0.30) {                                                    
                                                                                       
                                                                                       
                    targetList = item.parentNode;                                      
                                                                                       
                                                                                       
                    newParentId =                                                      
                        item.parentElement &&                                          
                        item.parentElement.closest(                                    
                            'li[data-nav-uuid]'                                        
                        )                                                              
                            ? item.parentElement                                       
                                .closest('li[data-nav-uuid]')                          
                                .dataset.navUuid                                       
                            : null;                                                    
                                                                                       
                                                                                       
                    targetList.insertBefore(dragged, item);                            
                }                                                                      
                                                                                       
                                                                                       
                /*                                                                     
                 * -----------------------------------------------------               
                 * 2. AUF DAS ZIEL                                                     
                 *                                                                     
                 * Das Ziel wird IMMER Parent.                                         
                 *                                                                     
                 * Egal ob es bereits Kinder hat oder nicht.                           
                 * -----------------------------------------------------               
                 */                                                                    
                else if (ratio <= 0.70) {                               
                                                                                       
                                                                                       
                    newParentId = item.dataset.navUuid;                                
                                                                                       
                                                                                       
                    /*                                                                 
                     * Vorhandene Kinderliste verwenden.                               
                     */                                                                
                    targetList = item.querySelector(                                   
                        ':scope > ul.dropdown-menu'                                    
                    );                                                                 
                                                                                       
                                                                                       
                    /*                                                                 
                     * Falls noch keine Kinder vorhanden sind,                         
                     * wird jetzt eine Kinderliste erzeugt.                            
                     */                                                                
                    if (!targetList) {                                                 
                                                                                       
                                                                                       
                        targetList = document.createElement('ul');                     
                                                                                       
                                                                                       
                        targetList.className =                                         
                            'dropdown-menu level-' +                                   
                            (                                                          
                                (parseInt(                                             
                                    item.dataset.level || '0',                         
                                    10                                                 
                                ) || 0) + 1                                            
                            );                                                         
                                                                                       
                                                                                       
                        item.appendChild(targetList);                                  
                    }                                                                  
                                                                                       
                                                                                       
                    targetList.appendChild(dragged);                                   
                }                                                                      
                                                                                       
                                                                                       
                /*                                                                     
                 * -----------------------------------------------------               
                 * 3. NACH DAS ZIEL                                                    
                 * -----------------------------------------------------               
                 */                                                                    
                else {                                                                 
                                                                                       
                                                                                       
                    targetList = item.parentNode;                                      
                                                                                       
                                                                                       
                    newParentId =                                                      
                        item.parentElement &&                                          
                        item.parentElement.closest(                                    
                            'li[data-nav-uuid]'                                        
                        )                                                              
                            ? item.parentElement                                       
                                .closest('li[data-nav-uuid]')                          
                                .dataset.navUuid                                       
                            : null;                                                    
                                                                                       
                                                                                       
                    targetList.insertBefore(                                           
                        dragged,                                                       
                        item.nextElementSibling                                        
                    );                                                                 
                }                                                                      
                                                                                       
                                                                                       
                /*                                                                     
                 * -----------------------------------------------------               
                 * NEUE POSITION ERMITTELN                                             
                 * -----------------------------------------------------               
                 */                                                                    
                const items = Array.from(                                              
                    targetList.querySelectorAll(                                       
                        ':scope > li[data-nav-uuid]'                                   
                    )                                                                  
                );                                                                     
                                                                                       
                                                                                       
                const newPosition = items.indexOf(dragged);                            
                                                                                       
                                                                                       
                event.stopPropagation();                                               
                                                                                       
                                                                                       
                if (newPosition < 0) {                                                 
                    alert(                                                             
                        'Neue Navigationposition konnte nicht bestimmt werden.'        
                    );                                                                 
                    window.location.reload();                                          
                    return;                                                            
                }                                                                      
                                                                                       
                                                                                       
                /*                                                                     
                 * -----------------------------------------------------               
                 * CSRF                                                                
                 * -----------------------------------------------------               
                 */                                                                    
                const csrfInput = document.querySelector(                              
                    'input[name="_csrf"]'                                              
                );                                                                     
                                                                                       
                                                                                       
                if (!csrfInput || !csrfInput.value) {                                  
                    alert('CSRF-Token fehlt.');                                        
                    window.location.reload();                                          
                    return;                                                            
                }                                                                      
                                                                                       
                                                                                       
                /*                                                                     
                 * -----------------------------------------------------               
                 * SERVER                                                              
                 * -----------------------------------------------------               
                 */                                                                    
                const data = new URLSearchParams();                                    
                                                                                       
                                                                                       
                data.append('nav_uuid', navUuid);                                      
                                                                                       
                                                                                       
                data.append(                                                           
                    'new_parent_id',                                                   
                    newParentId || ''                                                  
                );                                                                     
                                                                                       
                                                                                       
                data.append(                                                           
                    'new_position',                                                    
                    String(newPosition)                                                
                );                                                                     
                                                                                       
                                                                                       
                data.append(                                                           
                    '_csrf',                                                           
                    csrfInput.value                                                    
                );                                                                     
                                                                                       
                                                                                       
                fetch('/ajax/navigation/order', {                                      
                    method: 'POST',                                                    
                    credentials: 'same-origin',                                        
                    headers: {                                                         
                        'Content-Type':                                                
                            'application/x-www-form-urlencoded; charset=UTF-8'         
                    },                                                                 
                    body: data.toString()                                              
                })                                                                     
                .then(function (response) {                                            
                    return response.json();                                            
                })                                                                     
                .then(function (result) {                                              
                                                                                       
                                                                                       
                    if (result.status !== 'ok') {                                      
                        throw new Error(                                               
                            result.message ||                                          
                            'Navigation konnte nicht gespeichert werden.'              
                        );                                                             
                    }                                                                  
                                                                                       
                                                                                       
                    /*                                                                 
                     * Server hat die neue Hierarchie gespeichert.                     
                     */                                                                
                    window.location.reload();                                          
                })                                                                     
                .catch(function (error) {                                              
                    alert(error.message);                                              
                    window.location.reload();                                          
                });                                                                    
            });                                                                        
                                                                                       
                                                                                       
            /*                                                                         
             * ---------------------------------------------------------               
             * DOPPELKLICK                                                             
             *                                                                         
             * Zeigt den Drag-Handle nur für den ausgewählten                          
             * Navigationseintrag.                                                     
             * ---------------------------------------------------------               
             */                                                                        
            item.addEventListener('dblclick', function (event) {                       
                                                                                       
                                                                                       
                event.preventDefault();                                                
                event.stopPropagation();                                               
                                                                                       
                                                                                       
                nav.querySelectorAll(                                                  
                    '.nav-item.drag-handle-visible'                                    
                ).forEach(function (otherItem) {                                       
                    otherItem.classList.remove(                                        
                        'drag-handle-visible'                                          
                    );                                                                 
                });                                                                    
                                                                                       
                                                                                       
                item.classList.add('drag-handle-visible');                             
            });                                                                        
        });                                                                            
                                                                                                                                                                         
            /*                                                                         
             * ---------------------------------------------------------               
             * DROP AUF HAUPTMENÜ-EBENE                                                
             * ---------------------------------------------------------               
             */                                                                        
            nav.querySelectorAll(':scope > ul.nav-group').forEach(function (rootList) {
                rootList.addEventListener('dragover', function (event) {               
                    console.log(                                                       
                        'ROOT DRAGOVER',                                               
                        'target:',                                                     
                        event.target,                                                  
                        'rootList:',                                                   
                        rootList                                                       
                    );                                                                 
                    event.preventDefault();                                            
                    event.dataTransfer.dropEffect = 'move';                            
                });                                                                    
                                                                                                                                                                             
                rootList.addEventListener('drop', function (event) {                   
                    const dragged = nav.querySelector(                                 
                        'li.navigation-dragging'                                       
                    );                                                                 
                                                                                       
                                                                                       
                    const targetItem = event.target.closest(                           
                        'li[data-nav-uuid]'                                            
                    );                                                                 
                                                                                                                                                                             
                    /*                                                                 
                     * Liegt das Drop-Ziel auf einem Menüpunkt,                        
                     * übernimmt dessen eigener LI-Drop-Handler.                       
                     * Der Root-Handler darf den Drop dann nicht                       
                     * vorzeitig abfangen.                                             
                     */                                                                
                    if (targetItem) {                                                  
                        return;                                                        
                    }                                                                  
                                                                                                                                                                             
                    console.log(                                                       
                        'ROOT DROP DEBUG',                                             
                        'dragged:',                                                    
                        dragged && dragged.dataset.navUuid,                            
                        'targetItem:',                                                 
                        targetItem && targetItem.dataset.navUuid,                      
                        'targetItem.parent:',                                          
                        targetItem && targetItem.parentElement,                        
                        'rootList:',                                                   
                        rootList,                                                      
                        'directChild:',                                                
                        targetItem && targetItem.parentElement === rootList            
                    );                                                                 
                                                                                                                                                                            
                    /*                                                                 
                     * Ein verschachteltes Element wird innerhalb                      
                     * der Hauptnavigation immer auf die Hauptebene                    
                     * gesetzt.                                                        
                     */                                                                
                    if (                                                               
                        dragged &&                                                     
                        dragged.parentElement !== rootList &&                          
                        rootList.contains(event.target) &&                             
                        !targetItem                                                    
                    ) {                                                                
                        event.preventDefault();                                        
                        event.stopPropagation();                                       
                                                                                       
                                                                                       
                        const items = Array.from(                                      
                            rootList.querySelectorAll(                                 
                                ':scope > li[data-nav-uuid]'                           
                            )                                                          
                        ).filter(function (item) {                                     
                            return item !== dragged;                                   
                        });                                                            
                                                                                       
                                                                                       
                        rootList.appendChild(dragged);                                 
                                                                                       
                                                                                       
                        const newPosition = items.length;                              
                        const navUuid = dragged.dataset.navUuid;                       
                                                                                       
                                                                                       
                        const csrfInput = document.querySelector(                      
                            'input[name="_csrf"]'                                      
                        );                                                             
                                                                                       
                                                                                       
                        if (!csrfInput || !csrfInput.value) {                          
                            alert('CSRF-Token fehlt.');                                
                            window.location.reload();                                  
                            return;                                                    
                        }                                                              
                                                                                       
                                                                                       
                        const data = new URLSearchParams();                            
                        data.append('nav_uuid', navUuid);                              
                        data.append('new_parent_id', '');                              
                        data.append('new_position', String(newPosition));              
                        data.append('_csrf', csrfInput.value);                         
                                                                                       
                                                                                       
                        fetch('/ajax/navigation/order', {                              
                            method: 'POST',                                            
                            credentials: 'same-origin',                                
                            headers: {                                                 
                                'Content-Type':                                        
                                    'application/x-www-form-urlencoded; charset=UTF-8' 
                            },                                                         
                            body: data.toString()                                      
                        })                                                             
                        .then(function (response) {                                    
                            return response.json();                                    
                        })                                                             
                        .then(function (result) {                                      
                            if (result.status !== 'ok') {                              
                                throw new Error(                                       
                                    result.message ||                                  
                                    'Navigation konnte nicht gespeichert werden.'      
                                );                                                     
                            }                                                          
                                                                                       
                                                                                       
                            window.location.reload();                                  
                        })                                                             
                        .catch(function (error) {                                      
                            alert(error.message);                                      
                            window.location.reload();                                  
                        });                                                            
                                                                                       
                                                                                       
                        return;                                                        
                    }                                                                  
                                                                                                                                                                             
                    /*                                                                 
                     * Verschachteltes Element auf einen Hauptmenüpunkt                
                     * ablegen = zurück auf die Hauptebene.                            
                     *                                                                 
                     * Capture-Phase verhindert, dass der normale                      
                     * li-Drop-Handler vorher als Parent-Drop arbeitet.                
                     */                                                                
                    if (                                                               
                        dragged &&                                                     
                        targetItem &&                                                  
                        targetItem.parentElement === rootList &&                       
                        dragged.parentElement !== rootList                             
                    ) {                                                                
                        event.preventDefault();                                        
                        event.stopPropagation();                                       
                                                                                       
                                                                                       
                        const items = Array.from(                                      
                            rootList.querySelectorAll(                                 
                                ':scope > li[data-nav-uuid]'                           
                            )                                                          
                        );                                                             
                                                                                       
                                                                                       
                        const targetIndex = items.indexOf(targetItem);                 
                                                                                       
                                                                                       
                        rootList.insertBefore(                                         
                            dragged,                                                   
                            targetIndex >= 0                                           
                                ? items[targetIndex + 1] || null                       
                                : null                                                 
                        );                                                             
                                                                                       
                                                                                       
                        const navUuid = dragged.dataset.navUuid;                       
                                                                                       
                                                                                       
                        if (!navUuid) {                                                
                            window.location.reload();                                  
                            return;                                                    
                        }                                                              
                                                                                       
                                                                                       
                        const csrfInput = document.querySelector(                      
                            'input[name="_csrf"]'                                      
                        );                                                             
                                                                                       
                                                                                       
                        if (!csrfInput || !csrfInput.value) {                          
                            alert('CSRF-Token fehlt.');                                
                            window.location.reload();                                  
                            return;                                                    
                        }                                                              
                                                                                       
                                                                                       
                        const data = new URLSearchParams();                            
                        data.append('nav_uuid', navUuid);                              
                        data.append('new_parent_id', '');                              
                        data.append(                                                   
                            'new_position',                                            
                            String(                                                    
                                Array.from(                                            
                                    rootList.querySelectorAll(                         
                                        ':scope > li[data-nav-uuid]'                   
                                    )                                                  
                                ).indexOf(dragged)                                     
                            )                                                          
                        );                                                             
                        data.append('_csrf', csrfInput.value);                         
                                                                                       
                                                                                       
                        fetch('/ajax/navigation/order', {                              
                            method: 'POST',                                            
                            credentials: 'same-origin',                                
                            headers: {                                                 
                                'Content-Type':                                        
                                    'application/x-www-form-urlencoded; charset=UTF-8' 
                            },                                                         
                            body: data.toString()                                      
                        })                                                             
                        .then(function (response) {                                    
                            return response.json();                                    
                        })                                                             
                        .then(function (result) {                                      
                            if (result.status !== 'ok') {                              
                                throw new Error(                                       
                                    result.message ||                                  
                                    'Navigation konnte nicht gespeichert werden.'      
                                );                                                     
                            }                                                          
                                                                                                                                                                             
                            window.location.reload();                                  
                        })                                                             
                        .catch(function (error) {                                      
                            alert(error.message);                                      
                            window.location.reload();                                  
                        });                                                            
                                                                                                                                                                              
                        return;                                                        
                    }                                                                  
                                                                                                                                                                             
                    event.preventDefault();                                            
                                                                                                                                                                             
                    if (                                                               
                        !dragged ||                                                    
                        rootList.contains(event.target) === false                      
                    ) {                                                                
                        return;                                                        
                    }                                                                  
                                                                                                                                                                             
                    const items = Array.from(                                          
                        rootList.querySelectorAll(':scope > li[data-nav-uuid]')        
                    );                                                                 
                                                                                                                                                                             
                    rootList.appendChild(dragged);                                     
                                                                                                                                                                             
                    const newPosition = items.filter(function (item) {                 
                        return item !== dragged;                                       
                    }).length;                                                         
                                                                                                                                                                             
                    const navUuid = dragged.dataset.navUuid;                           
                                                                                       
                                                                                       
                    if (!navUuid) {                                                    
                        window.location.reload();                                      
                        return;                                                        
                    }                                                                  
                                                                                       
                                                                                       
                    const csrfInput = document.querySelector(                          
                        'input[name="_csrf"]'                                          
                    );                                                                 
                                                                                       
                                                                                       
                    if (!csrfInput || !csrfInput.value) {                              
                        alert('CSRF-Token fehlt.');                                    
                        window.location.reload();                                      
                        return;                                                        
                    }                                                                  
                                                                                       
                                                                                       
                    const data = new URLSearchParams();                                
                    data.append('nav_uuid', navUuid);                                  
                    data.append('new_parent_id', '');                                  
                    data.append('new_position', String(newPosition));                  
                    data.append('_csrf', csrfInput.value);                             
                                                                                       
                                                                                       
                    fetch('/ajax/navigation/order', {                                  
                        method: 'POST',                                                
                        credentials: 'same-origin',                                    
                        headers: {                                                     
                            'Content-Type':                                            
                                'application/x-www-form-urlencoded; charset=UTF-8'     
                        },                                                             
                        body: data.toString()                                          
                    })                                                                 
                    .then(function (response) {                                        
                        return response.json();                                        
                    })                                                                 
                    .then(function (result) {                                          
                        if (result.status !== 'ok') {                                  
                            throw new Error(                                           
                                result.message ||                                      
                                'Navigation konnte nicht gespeichert werden.'          
                            );                                                         
                        }                                                              
                                                                                       
                                                                                       
                        window.location.reload();                                      
                    })                                                                 
                    .catch(function (error) {                                          
                        alert(error.message);                                          
                        window.location.reload();                                      
                }, true);                                                              
                });                                                                    
            });                                                                        
                                                                                       
                                                                                       
    });                                                                                
});                                                                                    
                                                                                       
                                                                                       
// =====================================
// Admin-Formulare: Select und Feldwerte
// Wiederhergestellte Logik aus der
// vorherigen Version von page-admin.js
// =====================================
document.addEventListener('change', function (e) {

    // Checkbox: Mehrfachauswahl umschalten
    if (
        e.target instanceof HTMLInputElement &&
        e.target.type === 'checkbox' &&
        e.target.id === 'multi_table'
    ) {
        const singleSelect = document.getElementById('table_single');
        const multiSelect = document.getElementById('table_multi');

        if (singleSelect && multiSelect) {
            if (e.target.checked) {
                singleSelect.style.display = 'none';
                multiSelect.style.display = '';
            } else {
                multiSelect.style.display = 'none';
                singleSelect.style.display = '';
            }
        }

        return;
    }

    const select = e.target;

    if (!(select instanceof HTMLSelectElement)) {
        return;
    }

    // Ausgewählten Wert in das zugeordnete Feld übernehmen
    const fillTarget = select.dataset.fillTarget;

    if (fillTarget) {
        const targetField = document.getElementById(fillTarget);

        if (targetField) {
            targetField.value = select.value || '';
        }
    }

    // Seite bei entsprechender Konfiguration neu aufrufen
    if (select.dataset.redirectOnChange === '1') {
        const value = select.value;
        const url = new URL(window.location.href);

        if (value === '') {
            url.searchParams.delete(select.name);
        } else {
            url.searchParams.set(select.name, value);
        }

        window.location.href = url.toString();
    }
});


// =====================================

// =====================================
// GENERATOR AJAX CONFIRMATION
// =====================================

document.addEventListener('submit', function (event) {

    const form = event.target;

    if (!(form instanceof HTMLFormElement)) {
        return;
    }

    // Ausschließlich das Generatorformular erkennen.
    const isGeneratorForm = form.querySelector(
        '#multi_table, [name="generate_all"]'
    );

    if (!isGeneratorForm) {
        return;
    }

    event.preventDefault();

    if (form.dataset.generatorAjaxBusy === 'true') {
        return;
    }

    const submitter = event.submitter;

    // Ursprünglichen Submit-Button für den erneuten POST merken.
    form.__generatorSubmitter = submitter
        ? {
            name: submitter.name || '',
            value: submitter.value || ''
        }
        : null;

    sendGeneratorRequest(form, '');

});


// -------------------------------------
// GENERATOR AJAX REQUEST
// -------------------------------------

async function sendGeneratorRequest(form, decision) {

    if (form.dataset.generatorAjaxBusy === 'true') {
        return;
    }

    form.dataset.generatorAjaxBusy = 'true';

    const buttons = form.querySelectorAll(
        'button, input[type="submit"]'
    );

    buttons.forEach(button => {
        button.disabled = true;
    });

    try {

        const formData = new FormData(form);

        // Ursprünglichen Submit-Button wieder in die POST-Daten aufnehmen.
        const submitter = form.__generatorSubmitter;

        if (submitter && submitter.name) {
            formData.set(submitter.name, submitter.value);
        }

        formData.delete('generator_decision');

        if (decision !== '') {
            formData.set('generator_decision', decision);
        }

        const response = await fetch(
            form.action || window.location.href,
            {
                method: 'POST',
                body: formData,
                credentials: 'same-origin',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json'
                }
            }
        );

        const result = await response.json();

        if (!response.ok) {
            throw new Error(
                result.message || 'Generator-Anfrage fehlgeschlagen.'
            );
        }

        renderGeneratorResult(form, result);

    } catch (error) {

        renderGeneratorMessage(
            form,
            error.message || 'Unbekannter Generatorfehler.',
            'form-error'
        );

    } finally {

        form.dataset.generatorAjaxBusy = 'false';

        buttons.forEach(button => {
            button.disabled = false;
        });

    }
}


// -------------------------------------
// GENERATOR RESULT DARSTELLEN
// -------------------------------------

function renderGeneratorResult(form, result) {

    removeGeneratorResult(form);

    if (result.confirmation === true) {

        const container = document.createElement('div');
        container.className = 'generator-confirmation generator-ajax-result';

        const message = document.createElement('div');
        message.className = 'form-message form-error';
        message.textContent = result.message || '';

        const buttonContainer = document.createElement('div');
        buttonContainer.className = 'generator-confirmation-buttons';

        const yesButton = document.createElement('button');
        yesButton.type = 'button';
        yesButton.className = 'btn btn-primary';
        yesButton.textContent = 'Ja';

        const noButton = document.createElement('button');
        noButton.type = 'button';
        noButton.className = 'btn btn-secondary';
        noButton.textContent = 'Nein';

        yesButton.addEventListener('click', function () {
            sendGeneratorRequest(form, 'yes');
        });

        noButton.addEventListener('click', function () {
            sendGeneratorRequest(form, 'no');
        });

        buttonContainer.append(yesButton, noButton);
        container.append(message, buttonContainer);

        form.prepend(container);

        return;
    }

    if (result.success === true) {

        renderGeneratorMessage(
            form,
            result.message || 'Generator erfolgreich ausgeführt.',
            'form-success'
        );

        return;
    }

    renderGeneratorMessage(
        form,
        result.message || 'Generator-Vorgang wurde beendet.',
        result.status === 'cancelled'
            ? 'form-message'
            : 'form-error'
    );

}


// -------------------------------------
// GENERATOR MELDUNG
// -------------------------------------

function renderGeneratorMessage(form, messageText, messageClass) {

    removeGeneratorResult(form);

    const container = document.createElement('div');
    container.className = 'generator-ajax-result';

    const message = document.createElement('div');
    message.className = 'form-message ' + messageClass;
    message.textContent = messageText;

    container.append(message);
    form.prepend(container);

}


// -------------------------------------
// ALTE GENERATOR MELDUNG ENTFERNEN
// -------------------------------------

function removeGeneratorResult(form) {

    form.querySelectorAll('.generator-ajax-result').forEach(element => {
        element.remove();
    });

}



// FORM RESET AFTER SUCCESSFUL SAVE
// =====================================

document.addEventListener('DOMContentLoaded', function () {

    document.querySelectorAll('form[data-reset-form="true"]').forEach(function (form) {

        form.querySelectorAll('input, textarea, select').forEach(function (field) {

            if (
                field.name === '_csrf' ||
                field.name === 'form_id' ||
                field.type === 'submit' ||
                field.type === 'button'
            ) {
                return;
            }

            if (field.type === 'checkbox' || field.type === 'radio') {
                field.checked = false;
                return;
            }

            if (field.tagName === 'SELECT') {
                field.selectedIndex = 0;
                return;
            }

            field.value = '';
        });

        form.dispatchEvent(new Event('reset', {
            bubbles: true
        }));

        console.log(
            'FORM RESET:',
            form.querySelector('input[name="form_id"]')?.value
        );
    });

});
