<?php
namespace App\Support;
use App\Models\User;
final class AdminAccess {
    public const ROLES=['support'=>'Support operator','catalogue'=>'Catalogue reviewer','finance'=>'Finance operator','content'=>'Content editor','operations'=>'System operator','partner'=>'Partner manager','disabled'=>'Disabled'];
    private const PERMISSIONS=[
        'support'=>['tickets'], 'catalogue'=>['catalogue'], 'finance'=>['finance'],
        'content'=>['content'], 'operations'=>['monitor','system'], 'partner'=>['partners-read'],
    ];
    public static function role(?User $u): string {
        if(!$u || !$u->is_admin || $u->is_partner) return 'none';
        // Existing RC2 administrators retain their original privileges. Never use this fallback for new staff.
        return $u->admin_role ?? 'super';
    }
    public static function allows(?User $u,string $permission): bool {
        $role=self::role($u);
        return $role==='super' || in_array($permission,self::PERMISSIONS[$role]??[],true);
    }
    public static function active(?User $u): bool {return self::role($u)==='super' || isset(self::PERMISSIONS[self::role($u)]);}
    public static function home(?User $u): string {return match(self::role($u)){'support'=>'/admin/tickets','catalogue'=>'/admin/medicines','finance'=>'/admin/finance','content'=>'/admin/content','operations'=>'/admin/monitor','partner'=>'/admin/requests',default=>'/admin'};}
}
