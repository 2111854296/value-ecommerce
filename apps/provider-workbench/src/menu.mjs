export const menus=[
 {key:'overview',label:'工作台概览'},
 {key:'regions',label:'区域管理',permission:'provider-regions',path:'provider/regions'},
 {key:'teams',label:'团队管理',permission:'provider-teams',path:'provider/teams'}
];
export const allowedMenus=permissions=>menus.filter(m=>!m.permission||(Array.isArray(permissions)&&permissions.includes(m.permission)));
