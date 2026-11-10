<?php                                                                                               
                                                                                                    
                                                                                                    
declare(strict_types=1);                                                                            
                                                                                                    
                                                                                                    
namespace CMS\Application\Handler\Generator;                                                        
                                                                                                    
                                                                                                    
use mysqli;                                                                                         
use RuntimeException;                                                                               
use Throwable;                                                                                      
                                                                                                    
                                                                                                    
final class GenerateAllGenerator                                                                    
{                                                                                                   
    private mysqli $db;                                                                             
                                                                                                    
                                                                                                    
    public function __construct(mysqli $db)                                                         
    {                                                                                               
        $this->db = $db;                                                                            
    }                                                                                               
                                                                                                    
                                                                                                    
    /**                                                                                             
     * Führt den kompletten Generator aus.                                                          
     *                                                                                              
     * @param array<string,mixed> $postData                                                         
     *                                                                                              
     * @return array<string,mixed>                                                                  
     */                                                                                             
    public function handle(array $postData): array                                                  
    {                                                                                               
        try {                                                                                       
            /*                                                                                      
             * ---------------------------------------------------------                            
             * Generator-Bestätigung auswerten                                                      
             * ---------------------------------------------------------                            
             */                                                                                     
                                                                                                    
                                                                                                    
            $decision =                                                                             
                $this->stringValue(                                                                 
                    $postData['generator_decision']                                                 
                    ?? ''                                                                           
                );                                                                                  
                                                                                                    
                                                                                                    
            if (                                                                                    
                $decision !== ''                                                                    
                && isset($_SESSION['generator_pending'])                                            
                && is_array($_SESSION['generator_pending'])                                         
            ) {                                                                                     
                $pending =                                                                          
                    $_SESSION['generator_pending'];                                                 
                                                                                                    
                                                                                                    
                unset(                                                                              
                    $_SESSION['generator_pending']                                                  
                );                                                                                  
                                                                                                    
                                                                                                    
                if ($decision === 'no') {                                                           
                    return [                                                                        
                        'success' => false,                                                         
                        'status' => 'cancelled',                                                    
                        'message' =>                                                                
                            'Generator-Ausführung wurde abgebrochen.',                              
                    ];                                                                              
                }                                                                                   
                                                                                                    
                                                                                                    
                if (                                                                                
                    $decision === 'yes'                                                             
                    && isset($pending['config'])                                                    
                    && is_array($pending['config'])                                                 
                ) {                                                                                 
                    $config =                                                                       
                        $pending['config'];                                                         
                                                                                                    
                                                                                                    
                    /*                                                                              
                     * Die vorhandene Page verwenden.                                               
                     */                                                                             
                                                                                                    
                                                                                                    
                    if (                                                                            
                        isset($pending['existing_page'])                                            
                        && is_array($pending['existing_page'])                                      
                    ) {                                                                             
                        $existingPage =                                                             
                            $pending['existing_page'];                                              
                                                                                                    
                                                                                                    
                        $config['generate_page'] =                                                  
                            false;                                                                  
                                                                                                    
                                                                                                    
                        $config['own_page'] =                                                       
                            false;                                                                  
                                                                                                    
                                                                                                    
                        $config['page'] =                                                           
                            (string) (                                                              
                                $existingPage['page_uuid']                                          
                                ?? ''                                                               
                            );                                                                      
                                                                                                    
                                                                                                    
                        $config['slug_mode'] =                                                      
                            'existing';                                                             
                                                                                                    
                                                                                                    
                        $config['slug'] =                                                           
                            (string) (                                                              
                                $existingPage['slug']                                               
                                ?? ''                                                               
                            );                                                                      
                                                                                                    
                                                                                                    
                        $config['new_slug'] =                                                       
                            '';                                                                     
                                                                                                    
                                                                                                    
                        if (                                                                        
                            $config['navigation']                                                   
                            !== 'none'                                                              
                        ) {                                                                         
                            $navigationTitle =                                                      
                                trim(                                                               
                                    (string) (                                                      
                                        $existingPage['name']                                       
                                        ?? ''                                                       
                                    )                                                               
                                );                                                                  
                                                                                                    
                                                                                                    
                        }                                                                           
                    }                                                                               
                                                                                                    
                                                                                                    
                    $manager =                                                                      
                        new GeneratorManager(                                                       
                            $this->db                                                               
                        );                                                                          
                                                                                                    
                                                                                                    
                    $results =                                                                      
                        $manager->generate(                                                         
                            $config                                                                 
                        );                                                                          
                                                                                                    
                                                                                                    
                    return [                                                                        
                        'success' => true,                                                          
                        'message' =>                                                                
                            'Generator erfolgreich ausgeführt. '                                    
                            . 'Die vorhandene Page wurde verwendet.',                               
                        'config' => $config,                                                        
                        'results' => $results,                                                      
                    ];                                                                              
                }                                                                                   
            }                                                                                       
                                                                                                    
                                                                                                    
            error_log(                                                                              
                                                                                                    
                                                                                                    
                'GENERATOR RAW POST: '                                                              
                                                                                                    
                                                                                                    
                    . print_r($postData, true)                                                      
                                                                                                    
                                                                                                    
            );                                                                                      
                                                                                                    
                                                                                                    
            $config =                                                                               
                $this->buildConfig(                                                                 
                    $postData                                                                       
                );                                                                                  
                                                                                                    
                                                                                                    
            $this->validateConfig($config);                                                         
                                                                                                    
                                                                                                    
            /*                                                                                      
             * ---------------------------------------------------------                            
             * Bestehende Page prüfen                                                               
             * ---------------------------------------------------------                            
             *                                                                                      
             * Wenn der gewünschte Slug bereits existiert,                                          
             * wird NICHT automatisch weitergeneriert.                                              
             *                                                                                      
             * Die vollständige Konfiguration wird in der Session                                   
             * zwischengespeichert. Der Benutzer muss anschließend                                  
             * ausdrücklich entscheiden, ob die vorhandene Page                                     
             * verwendet werden soll.                                                               
             */                                                                                     
                                                                                                    
                                                                                                    
            $slugMode =                                                                             
                (string) ($config['slug_mode'] ?? 'new');                                           
                                                                                                    
                                                                                                    
            $pageSlug =                                                                             
                $slugMode === 'existing'                                                            
                    ? (string) ($config['slug'] ?? '')                                              
                    : (string) ($config['new_slug'] ?? '');                                         
                                                                                                    
                                                                                                    
            $pageSlug =                                                                             
                strtolower(                                                                         
                    trim($pageSlug)                                                                 
                );                                                                                  
                                                                                                    
                                                                                                    
            $existingPage =                                                                         
                $this->findPageBySlug(                                                              
                    $pageSlug                                                                       
                );                                                                                  
                                                                                                    
                                                                                                    
            if ($existingPage !== null) {                                                           
                $_SESSION['generator_pending'] = [                                                  
                    'config' => $config,                                                            
                    'existing_page' => $existingPage,                                               
                ];                                                                                  
                                                                                                    
                                                                                                    
                return [                                                                            
                    'success' => false,                                                             
                                                                                                    
                                                                                                    
                    'status' => 'confirm',                                                          
                                                                                                    
                                                                                                    
                    'confirmation' => true,                                                         
                                                                                                    
                                                                                                    
                    'message' =>                                                                    
                        'Page mit Slug "'                                                           
                        . $existingPage['slug']                                                     
                        . '" existiert bereits. '                                                   
                        . 'Soll die vorhandene Page verwendet werden?',                             
                                                                                                    
                                                                                                    
                    'existing_page' =>                                                              
                        $existingPage,                                                              
                ];                                                                                  
            }                                                                                       
                                                                                                    
                                                                                                    
            $manager = new GeneratorManager($this->db);                                             
                                                                                                    
                                                                                                    
            if (!method_exists($manager, 'generate')) {                                             
                throw new RuntimeException(                                                         
                    'GeneratorManager::generate() wurde nicht gefunden.'                            
                );                                                                                  
            }                                                                                       
                                                                                                    
                                                                                                    
            $results = $manager->generate($config);                                                 
                                                                                                    
                                                                                                    
            return [                                                                                
                'success' => true,                                                                  
                                                                                                    
                                                                                                    
                'message' =>                                                                        
                'Generator erfolgreich ausgeführt.',                                                
                                                                                                    
                                                                                                    
                'config' =>                                                                         
                $config,                                                                            
                                                                                                    
                                                                                                    
                'results' =>                                                                        
                $results,                                                                           
            ];                                                                                      
        } catch (Throwable $e) {                                                                    
                                                                                                    
                                                                                                    
            error_log(                                                                              
                '========== GENERATOR EXCEPTION =========='                                         
            );                                                                                      
                                                                                                    
                                                                                                    
            error_log(                                                                              
                'GENERATOR EXCEPTION CLASS: '                                                       
                . get_class($e)                                                                     
            );                                                                                      
                                                                                                    
                                                                                                    
            error_log(                                                                              
                'GENERATOR EXCEPTION MESSAGE: '                                                     
                . $e->getMessage()                                                                  
            );                                                                                      
                                                                                                    
                                                                                                    
            error_log(                                                                              
                'GENERATOR EXCEPTION FILE: '                                                        
                . $e->getFile()                                                                     
            );                                                                                      
                                                                                                    
                                                                                                    
            error_log(                                                                              
                'GENERATOR EXCEPTION LINE: '                                                        
                . $e->getLine()                                                                     
            );                                                                                      
                                                                                                    
                                                                                                    
            error_log(                                                                              
                'GENERATOR EXCEPTION TRACE: '                                                       
                . $e->getTraceAsString()                                                            
            );                                                                                      
                                                                                                    
                                                                                                    
            return [                                                                                
                'success' => false,                                                                 
                                                                                                    
                                                                                                    
                'message' =>                                                                        
                $e->getMessage(),                                                                   
                                                                                                    
                                                                                                    
                'error' => [                                                                        
                    'class' =>                                                                      
                    $e::class,                                                                      
                                                                                                    
                                                                                                    
                    'code' =>                                                                       
                    $e->getCode(),                                                                  
                ],                                                                                  
            ];                                                                                      
        }                                                                                           
    }                                                                                               
                                                                                                    
                                                                                                    
    /**                                                                                             
     * Baut die Generator-Konfiguration aus POST-Daten.                                             
     *                                                                                              
     * @param array<string,mixed> $postData                                                         
     *                                                                                              
     * @return array<string,mixed>                                                                  
     */                                                                                             
    private function buildConfig(array $postData): array                                            
    {                                                                                               
        $data = $this->flattenPostData($postData);                                                  
                                                                                                    
                                                                                                    
        /*                                                                                          
         * ---------------------------------------------------------                                
         * Basis                                                                                    
         * ---------------------------------------------------------                                
         */                                                                                         
                                                                                                    
                                                                                                    
        $table =                                                                                    
            $this->stringValue(                                                                     
                $data['table']                                                                      
                    ?? $data['db_table']                                                            
                    ?? ''                                                                           
            );                                                                                      
                                                                                                    
                                                                                                    
        $formType =                                                                                 
            $this->stringValue(                                                                     
                $data['form_type']                                                                  
                    ?? 'entry'                                                                      
            );                                                                                      
                                                                                                    
                                                                                                    
        $formHandler =                                                                              
            $this->stringValue(                                                                     
                $data['form_handler']                                                               
                    ?? 'entry'                                                                      
            );                                                                                      
                                                                                                    
                                                                                                    
        $saveKey =                                                                                  
            $this->stringValue(                                                                     
                $data['save_key']                                                                   
                    ?? $data['form_key']                                                            
                    ?? ''                                                                           
            );                                                                                      
                                                                                                    
                                                                                                    
        /*                                                                                          
         * ---------------------------------------------------------                                
         * Page                                                                                     
         * ---------------------------------------------------------                                
         */                                                                                         
                                                                                                    
                                                                                                    
        $ownPage =                                                                                  
            $this->boolValue(                                                                       
                $data['own_page']                                                                   
                    ?? false                                                                        
            );                                                                                      
                                                                                                    
                                                                                                    
        $page =                                                                                     
            $this->stringValue(                                                                     
                $data['page']                                                                       
                    ?? $data['page_uuid']                                                           
                    ?? ''                                                                           
            );                                                                                      
                                                                                                    
                                                                                                    
        $slugMode =                                                                                 
            $this->stringValue(                                                                     
                $data['slug_mode']                                                                  
                    ?? 'new'                                                                        
            );                                                                                      
                                                                                                    
                                                                                                    
        $slug =                                                                                     
            $this->stringValue(                                                                     
                $data['slug']                                                                       
                    ?? ''                                                                           
            );                                                                                      
                                                                                                    
                                                                                                    
        $newSlug =                                                                                  
            $this->stringValue(                                                                     
                $data['new_slug']                                                                   
                    ?? ''                                                                           
            );                                                                                      
                                                                                                    
                                                                                                    
        /*                                                                                          
         * Page-Kontext                                                                             
         *                                                                                          
         * frontend                                                                                 
         * frontend-auth                                                                            
         * backend                                                                                  
         */                                                                                         
                                                                                                    
                                                                                                    
        $context =                                                                                  
            $this->stringValue(                                                                     
                $data['context']                                                                    
                    ?? 'frontend'                                                                   
            );                                                                                      
                                                                                                    
                                                                                                    
        /*                                                                                          
         * Berechtigungen der Page.                                                                 
         *                                                                                          
         * Beispiele:                                                                               
         * perm-view-admin                                                                          
         * perm-view-member                                                                         
         */                                                                                         
                                                                                                    
                                                                                                    
        $requiredPermissionId =                                                                     
            $this->nullableStringValue(                                                             
                $data['required_permission_id']                                                     
                    ?? null                                                                         
            );                                                                                      
                                                                                                    
                                                                                                    
        /*                                                                                          
         * Navigation-ID der Page.                                                                  
         *                                                                                          
         * Die Navigation ergibt sich aus der                                                       
         * vorhandenen Berechtigung.                                                                
         *                                                                                          
         * perm-view-admin  -> adminNav                                                             
         * perm-view-member -> memberNav                                                            
         * sonst            -> generalNav                                                           
         */                                                                                         
                                                                                                    
                                                                                                    
        $navId = match ($requiredPermissionId) {                                                    
            'perm-view-admin' => 'adminNav',                                                        
            'perm-view-member' => 'memberNav',                                                      
            default => 'generalNav',                                                                
        };                                                                                          
                                                                                                    
                                                                                                    
        /*                                                                                          
         * Sichtbarkeit:                                                                            
         *                                                                                          
         * public                                                                                   
         * guest                                                                                    
         * logged_in                                                                                
         */                                                                                         
                                                                                                    
                                                                                                    
        $authVisibility =                                                                           
            $this->stringValue(                                                                     
                $data['auth_visibility']                                                            
                    ?? 'public'                                                                     
            );                                                                                      
                                                                                                    
                                                                                                    
        /*                                                                                          
         * CSS-Kontext der Page.                                                                    
         *                                                                                          
         * Beispiele:                                                                               
         * admin                                                                                    
         * member                                                                                   
         * form-box                                                                                 
         */                                                                                         
                                                                                                    
                                                                                                    
        $pageCssId =                                                                                
            $this->nullableStringValue(                                                             
                $data['page_css_id']                                                                
                    ?? null                                                                         
            );                                                                                      
                                                                                                    
                                                                                                    
        /*                                                                                          
         * Meta-Daten.                                                                              
         */                                                                                         
                                                                                                    
                                                                                                    
        $metaTitle =                                                                                
            $this->nullableStringValue(                                                             
                $data['meta_title']                                                                 
                    ?? null                                                                         
            );                                                                                      
                                                                                                    
                                                                                                    
        $metaDescription =                                                                          
            $this->nullableStringValue(                                                             
                $data['meta_description']                                                           
                    ?? null                                                                         
            );                                                                                      
                                                                                                    
                                                                                                    
        /*                                                                                          
         * Page aktiv?                                                                              
         */                                                                                         
                                                                                                    
                                                                                                    
        $enabled =                                                                                  
            $this->boolValue(                                                                       
                $data['enabled']                                                                    
                    ?? true                                                                         
            );                                                                                      
                                                                                                    
                                                                                                    
        /*                                                                                          
         * Sortierung der Page.                                                                     
         */                                                                                         
                                                                                                    
                                                                                                    
        $sortOrder =                                                                                
            $this->nullableInt(                                                                     
                $data['sort_order']                                                                 
                    ?? 0                                                                            
            );                                                                                      
                                                                                                    
                                                                                                    
        /*                                                                                          
         * ---------------------------------------------------------                                
         * Navigation                                                                               
         * ---------------------------------------------------------                                
         */                                                                                         
                                                                                                    
                                                                                                    
        $navigation =                                                                               
            $this->stringValue(                                                                     
                $data['navigation']                                                                 
                    ?? 'none'                                                                       
            );                                                                                      
                                                                                                    
                                                                                                    
        $createNavigation =                                                                         
            $navigation !== 'none';                                                                 
                                                                                                    
                                                                                                    
        $navigationParentId =                                                                       
            $this->stringValue(                                                                     
                $data['navigation_parent_id']                                                       
                    ?? ''                                                                           
            );                                                                                      
                                                                                                    
                                                                                                    
        $navigationSlug =                                                                           
            $this->stringValue(                                                                     
                $data['navigation_slug']                                                            
                    ?? ''                                                                           
            );                                                                                      
                                                                                                    
                                                                                                    
        $navigationTranslationPlaceholder =                                                         
            $this->stringValue(                                                                     
                $data['navigation_translation_placeholder']                                         
                    ?? ''                                                                           
            );                                                                                      
                                                                                                    
                                                                                                    
        $navigationSortOrder =                                                                      
            $this->nullableInt(                                                                     
                $data['navigation_sort_order']                                                      
                    ?? null                                                                         
            );                                                                                      
                                                                                                    
                                                                                                    
        $navigationEnabled =                                                                        
            $this->boolValue(                                                                       
                $data['navigation_enabled']                                                         
                    ?? true                                                                         
            );                                                                                      
                                                                                                    
                                                                                                    
        $navigationAlign =                                                                          
            $this->stringValue(                                                                     
                $data['navigation_align']                                                           
                    ?? 'left'                                                                       
            );                                                                                      
                                                                                                    
                                                                                                    
        $navigationContextId =                                                                      
            $this->stringValue(                                                                     
                $data['navigation_context_id']                                                      
                    ?? 'admin'                                                                      
            );                                                                                      
                                                                                                    
                                                                                                    
        $navigationPermissionId =                                                                   
            $this->nullableStringValue(                                                             
                $data['navigation_permission_id']                                                   
                    ?? null                                                                         
            );                                                                                      
                                                                                                    
                                                                                                    
        $navigationAuthVisibility =                                                                 
            $this->stringValue(                                                                     
                $data['navigation_auth_visibility']                                                 
                    ?? 'public'                                                                     
            );                                                                                      
                                                                                                    
                                                                                                    
        /*                                                                                          
         * ---------------------------------------------------------                                
         * Weitere Generatoroptionen                                                                
         * ---------------------------------------------------------                                
         */                                                                                         
                                                                                                    
                                                                                                    
        $multiTable =                                                                               
            $this->boolValue(                                                                       
                $data['multi_table']                                                                
                    ?? false                                                                        
            );                                                                                      
                                                                                                    
                                                                                                    
        $entity =                                                                                   
            $this->stringValue(                                                                     
                $data['entity']                                                                     
                    ?? ''                                                                           
            );                                                                                      
                                                                                                    
                                                                                                    
        $module =                                                                                   
            $this->stringValue(                                                                     
                $data['module']                                                                     
                    ?? ''                                                                           
            );                                                                                      
                                                                                                    
                                                                                                    
        $namespace =                                                                                
            $this->stringValue(                                                                     
                $data['namespace']                                                                  
                    ?? ''                                                                           
            );                                                                                      
                                                                                                    
                                                                                                    
        $outputPath =                                                                               
            $this->stringValue(                                                                     
                $data['output_path']                                                                
                    ?? ''                                                                           
            );                                                                                      
                                                                                                    
                                                                                                    
        /*                                                                                          
         * ---------------------------------------------------------                                
         * Generation Flags                                                                         
         * ---------------------------------------------------------                                
         */                                                                                         
                                                                                                    
                                                                                                    
        $generateAll =                                                                              
            $this->boolValue(                                                                       
                $data['generate_all']                                                               
                    ?? true                                                                         
            );                                                                                      
                                                                                                    
                                                                                                    
        $generateJsonForm =                                                                         
            $this->boolValue(                                                                       
                $data['generate_json_form']                                                         
                    ?? $generateAll                                                                 
            );                                                                                      
                                                                                                    
                                                                                                    
        $generateCrud =                                                                             
            $this->boolValue(                                                                       
                $data['generate_crud']                                                              
                    ?? $generateAll                                                                 
            );                                                                                      
                                                                                                    
                                                                                                    
        $generateRepository =                                                                       
            $this->boolValue(                                                                       
                $data['generate_repository']                                                        
                    ?? $generateAll                                                                 
            );                                                                                      
                                                                                                    
                                                                                                    
        $generateService =                                                                          
            $this->boolValue(                                                                       
                $data['generate_service']                                                           
                    ?? $generateAll                                                                 
            );                                                                                      
                                                                                                    
                                                                                                    
        $generateController =                                                                       
            $this->boolValue(                                                                       
                $data['generate_controller']                                                        
                    ?? $generateAll                                                                 
            );                                                                                      
                                                                                                    
                                                                                                    
        /*                                                                                          
         * ---------------------------------------------------------                                
         * Ergebnis                                                                                 
         * ---------------------------------------------------------                                
         */                                                                                         
                                                                                                    
                                                                                                    
        return [                                                                                    
            'table' =>                                                                              
            $table,                                                                                 
                                                                                                    
                                                                                                    
            'db_table' =>                                                                           
            $table,                                                                                 
                                                                                                    
                                                                                                    
            'form_type' =>                                                                          
            $formType,                                                                              
                                                                                                    
                                                                                                    
            'form_handler' =>                                                                       
            $formHandler,                                                                           
                                                                                                    
                                                                                                    
            'save_key' =>                                                                           
            $saveKey,                                                                               
                                                                                                    
                                                                                                    
            /*                                                                                      
             * Page                                                                                 
             */                                                                                     
                                                                                                    
                                                                                                    
            'own_page' =>                                                                           
            $ownPage,                                                                               
                                                                                                    
                                                                                                    
            'page' =>                                                                               
            $page,                                                                                  
                                                                                                    
                                                                                                    
            'page_uuid' =>                                                                          
            '',                                                                                     
                                                                                                    
                                                                                                    
            'page_slug' =>                                                                          
            '',                                                                                     
                                                                                                    
                                                                                                    
            'slug_mode' =>                                                                          
            $slugMode,                                                                              
                                                                                                    
                                                                                                    
            'slug' =>                                                                               
            $slug,                                                                                  
                                                                                                    
                                                                                                    
            'new_slug' =>                                                                           
            $newSlug,                                                                               
                                                                                                    
                                                                                                    
            'context' =>                                                                            
            $context,                                                                               
                                                                                                    
                                                                                                    
            'nav_id' =>                                                                             
            $navId,                                                                                 
                                                                                                    
                                                                                                    
            'required_permission_id' =>                                                             
            $requiredPermissionId,                                                                  
                                                                                                    
                                                                                                    
            'page_css_id' =>                                                                        
            $pageCssId,                                                                             
                                                                                                    
                                                                                                    
            'auth_visibility' =>                                                                    
            $authVisibility,                                                                        
                                                                                                    
                                                                                                    
            'meta_title' =>                                                                         
            $metaTitle,                                                                             
                                                                                                    
                                                                                                    
            'meta_description' =>                                                                   
            $metaDescription,                                                                       
                                                                                                    
                                                                                                    
            'enabled' =>                                                                            
            $enabled,                                                                               
                                                                                                    
                                                                                                    
            'sort_order' =>                                                                         
            $sortOrder,                                                                             
                                                                                                    
                                                                                                    
            /*                                                                                      
             * Navigation                                                                           
             */                                                                                     
                                                                                                    
                                                                                                    
            'create_navigation' =>                                                                  
            $createNavigation,                                                                      
                                                                                                    
                                                                                                    
            'navigation_parent_id' =>                                                               
            $navigationParentId,                                                                    
                                                                                                    
                                                                                                    
            'navigation_slug' =>                                                                    
            $navigationSlug,                                                                        
                                                                                                    
                                                                                                    
            'navigation_translation_placeholder' =>                                                 
            $navigationTranslationPlaceholder,                                                      
                                                                                                    
                                                                                                    
            'navigation_sort_order' =>                                                              
            $navigationSortOrder,                                                                   
                                                                                                    
                                                                                                    
            'navigation_enabled' =>                                                                 
            $navigationEnabled,                                                                     
                                                                                                    
                                                                                                    
            'navigation_align' =>                                                                   
            $navigationAlign,                                                                       
                                                                                                    
                                                                                                    
            'navigation_context_id' =>                                                              
            $navigationContextId,                                                                   
                                                                                                    
                                                                                                    
            'navigation_permission_id' =>                                                           
            $navigationPermissionId,                                                                
                                                                                                    
                                                                                                    
            'navigation_auth_visibility' =>                                                         
            $navigationAuthVisibility,                                                              
                                                                                                    
                                                                                                    
            /*                                                                                      
             * Weitere Generatoroptionen                                                            
             */                                                                                     
                                                                                                    
                                                                                                    
            'multi_table' =>                                                                        
            $multiTable,                                                                            
                                                                                                    
                                                                                                    
            'entity' =>                                                                             
            $entity,                                                                                
                                                                                                    
                                                                                                    
            'module' =>                                                                             
            $module,                                                                                
                                                                                                    
                                                                                                    
            'namespace' =>                                                                          
            $namespace,                                                                             
                                                                                                    
                                                                                                    
            'output_path' =>                                                                        
            $outputPath,                                                                            
                                                                                                    
                                                                                                    
            /*                                                                                      
             * Generation Flags                                                                     
             */                                                                                     
                                                                                                    
                                                                                                    
            'generate_all' =>                                                                       
            $generateAll,                                                                           
                                                                                                    
                                                                                                    
            'generate_json_form' =>                                                                 
            $generateJsonForm,                                                                      
                                                                                                    
                                                                                                    
            'generate_crud' =>                                                                      
            $generateCrud,                                                                          
                                                                                                    
                                                                                                    
            'generate_repository' =>                                                                
            $generateRepository,                                                                    
                                                                                                    
                                                                                                    
            'generate_service' =>                                                                   
            $generateService,                                                                       
                                                                                                    
                                                                                                    
            'generate_controller' =>                                                                
            $generateController,                                                                    
        ];                                                                                          
    }                                                                                               
                                                                                                    
                                                                                                    
    /**                                                                                             
     * Validiert die Generator-Konfiguration.                                                       
     *                                                                                              
     * @param array<string,mixed> $config                                                           
     */                                                                                             
    private function validateConfig(array $config): void                                            
    {                                                                                               
        /*                                                                                          
         * ---------------------------------------------------------                                
         * Basis                                                                                    
         * ---------------------------------------------------------                                
         */                                                                                         
                                                                                                    
                                                                                                    
        if ($config['table'] === '') {                                                              
            throw new RuntimeException(                                                             
                'Es wurde keine Datenbanktabelle angegeben.'                                        
            );                                                                                      
        }                                                                                           
                                                                                                    
                                                                                                    
        if ($config['form_type'] === '') {                                                          
            throw new RuntimeException(                                                             
                'Es wurde kein Formulartyp angegeben.'                                              
            );                                                                                      
        }                                                                                           
                                                                                                    
                                                                                                    
        if ($config['save_key'] === '') {                                                           
            throw new RuntimeException(                                                             
                'Es wurde kein Form Key angegeben.'                                                 
            );                                                                                      
        }                                                                                           
                                                                                                    
                                                                                                    
        /*                                                                                          
         * ---------------------------------------------------------                                
         * Page                                                                                     
         * ---------------------------------------------------------                                
         */                                                                                         
                                                                                                    
                                                                                                    
        $context =                                                                                  
            (string) $config['context'];                                                            
                                                                                                    
                                                                                                    
        $allowedContexts = [                                                                        
            'frontend',                                                                             
            'frontend-auth',                                                                        
            'backend',                                                                              
        ];                                                                                          
                                                                                                    
                                                                                                    
        if (!in_array($context, $allowedContexts, true)) {                                          
            throw new RuntimeException(                                                             
                'Ungültiger Page-Kontext: ' . $context                                              
            );                                                                                      
        }                                                                                           
                                                                                                    
                                                                                                    
        $authVisibility =                                                                           
            (string) $config['auth_visibility'];                                                    
                                                                                                    
                                                                                                    
        $allowedVisibility = [                                                                      
            'public',                                                                               
            'guest',                                                                                
            'logged_in',                                                                            
        ];                                                                                          
                                                                                                    
                                                                                                    
        if (                                                                                        
            !in_array(                                                                              
                $authVisibility,                                                                    
                $allowedVisibility,                                                                 
                true                                                                                
            )                                                                                       
        ) {                                                                                         
            throw new RuntimeException(                                                             
                'Ungültige Page-Sichtbarkeit: '                                                     
                    . $authVisibility                                                               
            );                                                                                      
        }                                                                                           
                                                                                                    
                                                                                                    
        $slugMode =                                                                                 
            (string) $config['slug_mode'];                                                          
                                                                                                    
                                                                                                    
        if (                                                                                        
            $config['own_page']                                                                     
            && !in_array(                                                                           
                $slugMode,                                                                          
                ['existing', 'new'],                                                                
                true                                                                                
            )                                                                                       
        ) {                                                                                         
            throw new RuntimeException(                                                             
                'Ungültiger Slug-Modus.'                                                            
            );                                                                                      
        }                                                                                           
                                                                                                    
                                                                                                    
        if (                                                                                        
            $slugMode === 'existing'                                                                
            && $config['slug'] === ''                                                               
        ) {                                                                                         
            throw new RuntimeException(                                                             
                'Bei einem vorhandenen Slug muss ein Slug angegeben werden.'                        
            );                                                                                      
        }                                                                                           
                                                                                                    
                                                                                                    
        if (                                                                                        
            $config['own_page']                                                                     
            && $slugMode === 'new'                                                                  
            && $config['new_slug'] === ''                                                           
        ) {                                                                                         
            throw new RuntimeException(                                                             
                'Bei einem neuen Slug muss ein neuer Slug angegeben werden.'                        
            );                                                                                      
        }                                                                                           
                                                                                                    
                                                                                                    
        if (                                                                                        
            $config['own_page']                                                                     
            && $slugMode === 'new'                                                                  
            && !preg_match(                                                                         
                '/^[a-z0-9]+(?:-[a-z0-9]+)*$/',                                                     
                (string) $config['new_slug']                                                        
            )                                                                                       
        ) {                                                                                         
            throw new RuntimeException(                                                             
                'Der neue Slug ist ungültig. Erlaubt sind Kleinbuchstaben, Zahlen und Bindestriche.'
            );                                                                                      
        }                                                                                           
                                                                                                    
                                                                                                    
        /*                                                                                          
         * ---------------------------------------------------------                                
         * Navigation                                                                               
         * ---------------------------------------------------------                                
         */                                                                                         
                                                                                                    
                                                                                                    
        if ($config['create_navigation']) {                                                         
            if ($config['navigation_context_id'] === '') {                                          
                throw new RuntimeException(                                                         
                    'Für die Navigation muss ein context_id angegeben werden.'                      
                );                                                                                  
            }                                                                                       
                                                                                                    
                                                                                                    
            $navigationAlign =                                                                      
                (string) $config['navigation_align'];                                               
                                                                                                    
                                                                                                    
            if (                                                                                    
                !in_array(                                                                          
                    $navigationAlign,                                                               
                    ['left', 'right'],                                                              
                    true                                                                            
                )                                                                                   
            ) {                                                                                     
                throw new RuntimeException(                                                         
                    'Ungültige Navigation-Ausrichtung.'                                             
                );                                                                                  
            }                                                                                       
                                                                                                    
                                                                                                    
            $navigationVisibility =                                                                 
                (string) $config['navigation_auth_visibility'];                                     
                                                                                                    
                                                                                                    
            if (                                                                                    
                !in_array(                                                                          
                    $navigationVisibility,                                                          
                    $allowedVisibility,                                                             
                    true                                                                            
                )                                                                                   
            ) {                                                                                     
                throw new RuntimeException(                                                         
                    'Ungültige Navigation-Sichtbarkeit: '                                           
                        . $navigationVisibility                                                     
                );                                                                                  
            }                                                                                       
                                                                                                    
                                                                                                    
            if (                                                                                    
                $config['navigation_parent_id'] !== ''                                              
                && !preg_match(                                                                     
                    '/^[a-f0-9-]{36}$/i',                                                           
                    (string) $config['navigation_parent_id']                                        
                )                                                                                   
            ) {                                                                                     
                throw new RuntimeException(                                                         
                    'Die Navigation parent_id ist keine gültige UUID.'                              
                );                                                                                  
            }                                                                                       
                                                                                                    
                                                                                                    
            if (                                                                                    
                $config['navigation_sort_order'] !== null                                           
                && $config['navigation_sort_order'] < 0                                             
            ) {                                                                                     
                throw new RuntimeException(                                                         
                    'Die Navigation sort_order darf nicht negativ sein.'                            
                );                                                                                  
            }                                                                                       
        }                                                                                           
    }                                                                                               
                                                                                                    
                                                                                                    
    /**                                                                                             
     * Sucht eine vorhandene Page anhand des Slugs.                                                 
     *                                                                                              
     * @return array<string,string>|null                                                            
     */                                                                                             
    private function findPageBySlug(                                                                
        string $slug                                                                                
    ): ?array {                                                                                     
        $sql = '                                                                                    
            SELECT                                                                                  
                page_uuid,                                                                          
                slug,                                                                               
                name,                                                                               
                translation_key                                                                     
            FROM page                                                                               
            WHERE slug = ?                                                                          
            LIMIT 1                                                                                 
        ';                                                                                          
                                                                                                    
                                                                                                    
        $stmt =                                                                                     
            $this->db->prepare(                                                                     
                $sql                                                                                
            );                                                                                      
                                                                                                    
                                                                                                    
        if (!$stmt) {                                                                               
            throw new RuntimeException(                                                             
                'GenerateAllGenerator: '                                                            
                . 'Page-SELECT konnte nicht vorbereitet werden: '                                   
                . $this->db->error                                                                  
            );                                                                                      
        }                                                                                           
                                                                                                    
                                                                                                    
        $stmt->bind_param(                                                                          
            's',                                                                                    
            $slug                                                                                   
        );                                                                                          
                                                                                                    
                                                                                                    
        if (!$stmt->execute()) {                                                                    
            $error =                                                                                
                $stmt->error;                                                                       
                                                                                                    
                                                                                                    
            $stmt->close();                                                                         
                                                                                                    
                                                                                                    
            throw new RuntimeException(                                                             
                'GenerateAllGenerator: '                                                            
                . 'Page-SELECT fehlgeschlagen: '                                                    
                . $error                                                                            
            );                                                                                      
        }                                                                                           
                                                                                                    
                                                                                                    
        $result =                                                                                   
            $stmt->get_result();                                                                    
                                                                                                    
                                                                                                    
        if (                                                                                        
            $result === false                                                                       
            || $result->num_rows === 0                                                              
        ) {                                                                                         
            $stmt->close();                                                                         
                                                                                                    
                                                                                                    
            return null;                                                                            
        }                                                                                           
                                                                                                    
                                                                                                    
        $row =                                                                                      
            $result->fetch_assoc();                                                                 
                                                                                                    
                                                                                                    
        $stmt->close();                                                                             
                                                                                                    
                                                                                                    
        if (!is_array($row)) {                                                                      
            return null;                                                                            
        }                                                                                           
                                                                                                    
                                                                                                    
        return [                                                                                    
            'page_uuid' =>                                                                          
                (string)                                                                            
                ($row['page_uuid'] ?? ''),                                                          
                                                                                                    
                                                                                                    
            'slug' =>                                                                               
                (string)                                                                            
                ($row['slug'] ?? ''),                                                               
                                                                                                    
                                                                                                    
            'name' =>                                                                               
                (string)                                                                            
                ($row['name'] ?? ''),                                                               
                                                                                                    
                                                                                                    
            'fk_translation_placeholder' =>                                                         
                (string)                                                                            
                ($row['fk_translation_placeholder'] ?? ''),                                         
        ];                                                                                          
    }                                                                                               
                                                                                                    
                                                                                                    
    /**                                                                                             
     * Flacht mögliche verschachtelte POST-Daten ab.                                                
     *                                                                                              
     * @param array<string,mixed> $postData                                                         
     *                                                                                              
     * @return array<string,mixed>                                                                  
     */                                                                                             
    private function flattenPostData(                                                               
        array $postData                                                                             
    ): array {                                                                                      
        $result = [];                                                                               
                                                                                                    
                                                                                                    
        foreach ($postData as $key => $value) {                                                     
            if (is_array($value)) {                                                                 
                foreach (                                                                           
                    $this->flattenPostData($value)                                                  
                    as $nestedKey => $nestedValue                                                   
                ) {                                                                                 
                    $result[$nestedKey] =                                                           
                        $nestedValue;                                                               
                }                                                                                   
                                                                                                    
                                                                                                    
                continue;                                                                           
            }                                                                                       
                                                                                                    
                                                                                                    
            $result[(string) $key] =                                                                
                $value;                                                                             
        }                                                                                           
                                                                                                    
                                                                                                    
        return $result;                                                                             
    }                                                                                               
                                                                                                    
                                                                                                    
    /**                                                                                             
     * Konvertiert einen Wert in einen String.                                                      
     */                                                                                             
    private function stringValue(mixed $value): string                                              
    {                                                                                               
        if ($value === null) {                                                                      
            return '';                                                                              
        }                                                                                           
                                                                                                    
                                                                                                    
        if (is_scalar($value)) {                                                                    
            return trim((string) $value);                                                           
        }                                                                                           
                                                                                                    
                                                                                                    
        return '';                                                                                  
    }                                                                                               
                                                                                                    
                                                                                                    
    /**                                                                                             
     * String oder NULL.                                                                            
     */                                                                                             
    private function nullableStringValue(                                                           
        mixed $value                                                                                
    ): ?string {                                                                                    
        $value =                                                                                    
            $this->stringValue($value);                                                             
                                                                                                    
                                                                                                    
        return $value === ''                                                                        
            ? null                                                                                  
            : $value;                                                                               
    }                                                                                               
                                                                                                    
                                                                                                    
    /**                                                                                             
     * Konvertiert einen Wert zuverlässig in bool.                                                  
     */                                                                                             
    private function boolValue(mixed $value): bool                                                  
    {                                                                                               
        if (is_bool($value)) {                                                                      
            return $value;                                                                          
        }                                                                                           
                                                                                                    
                                                                                                    
        if (is_int($value)) {                                                                       
            return $value !== 0;                                                                    
        }                                                                                           
                                                                                                    
                                                                                                    
        if (is_float($value)) {                                                                     
            return $value !== 0.0;                                                                  
        }                                                                                           
                                                                                                    
                                                                                                    
        if (is_string($value)) {                                                                    
            return in_array(                                                                        
                strtolower(trim($value)),                                                           
                [                                                                                   
                    '1',                                                                            
                    'true',                                                                         
                    'yes',                                                                          
                    'on',                                                                           
                    'ja',                                                                           
                ],                                                                                  
                true                                                                                
            );                                                                                      
        }                                                                                           
                                                                                                    
                                                                                                    
        return false;                                                                               
    }                                                                                               
                                                                                                    
                                                                                                    
    /**                                                                                             
     * Integer oder NULL.                                                                           
     */                                                                                             
    private function nullableInt(                                                                   
        mixed $value                                                                                
    ): ?int {                                                                                       
        if ($value === null || $value === '') {                                                     
            return null;                                                                            
        }                                                                                           
                                                                                                    
                                                                                                    
        if (is_int($value)) {                                                                       
            return $value;                                                                          
        }                                                                                           
                                                                                                    
                                                                                                    
        if (is_numeric($value)) {                                                                   
            return (int) $value;                                                                    
        }                                                                                           
                                                                                                    
                                                                                                    
        return null;                                                                                
    }                                                                                               
}    