import type { ReactNode } from 'react';

/**
 * Our own drawing for each KIND of item, never a picture of the game. 32 by 32, in one hand with the ones of Minecraft Players:
 * --m is the colour, --d a darker one, --l a lighter one, --w wood.
 */
const turned = (inside: ReactNode) => <g transform='rotate(45 16 16)'>{inside}</g>;
const handle = <rect x='14.4' y='9' width='3.2' height='21' rx='1.6' fill='var(--w)' />;

const signs = {
    rifle: <><path d='M2 15.5h6.5l2-2.5H27v4.5H18l-1.6 7h-4.2l1-7H8.6L6 21.5H2z' fill='var(--m)' /><path d='M27 14h3.5v2.4H27zM18.6 17.5h4l1.2 6h-3.4z' fill='var(--d)' /><path d='M2 15.5h5.4L5.6 21.5H2z' fill='var(--w)' /></>,
    pistol: <><path d='M4 9h23.4c.6 0 1 .4 1 1v5c0 .6-.4 1-1 1H15.6l-3 9.6H6L9 16H4.6c-.4 0-.8-.4-.8-.8V9.4z' fill='var(--m)' /><path d='M9 16h6.6l-3 9.6H6z' fill='var(--w)' /><path d='M14.6 16.6h5.2v3.2a1.6 1.6 0 0 1-1.6 1.6h-5z' fill='none' stroke='var(--d)' strokeWidth='1.8' /></>,
    shotgun: <><path d='M12 11.5h18v3.4H12zM12 15.9h13v2.6H12z' fill='var(--m)' /><path d='M2 16.5 12 11v8l-3.6 1.4L5 24.5 2 23z' fill='var(--w)' /></>,
    launcher: <><rect x='3' y='11' width='26' height='7.6' rx='2' fill='var(--m)' /><path d='M3 11h4v7.6H3zM25.5 9.8h3.6v10h-3.6z' fill='var(--d)' /><path d='M12 18.6h4v6.8h-4zM19 18.6h3.4v4.8H19z' fill='var(--w)' /></>,
    bow: <><path d='M7 4c13 1 20 8 21 21' fill='none' stroke='var(--m)' strokeWidth='3.2' strokeLinecap='round' /><path d='M7 4 28 25' stroke='#c9ced6' strokeWidth='1.2' /></>,
    arrow: turned(<><rect x='15' y='7' width='2' height='18' fill='var(--w)' /><path d='M16 1 20 8.5h-8z' fill='var(--m)' /><path d='M16 22l4 3.5V31l-4-3-4 3v-5.5z' fill='#c9ced6' /></>),
    rounds: <><path d='M8 5c2 2 3 4.6 3 7.5H5C5 9.600 6 7 8 5zM16 5c2 2 3 4.6 3 7.5h-6C13 9.600 14 7 16 5zM24 5c2 2 3 4.6 3 7.5h-6C21 9.600 22 7 24 5z' fill='var(--l)' /><path d='M5 14h6v13H5zM13 14h6v13h-6zM21 14h6v13h-6z' fill='var(--m)' /><path d='M5 24.500h6V27H5zM13 24.500h6V27h-6zM21 24.500h6V27h-6z' fill='var(--d)' /></>,
    shells: <><path d='M5 5h9a1 1 0 0 1 1 1v15H4V6a1 1 0 0 1 1-1zM18 5h9a1 1 0 0 1 1 1v15H17V6a1 1 0 0 1 1-1z' fill='var(--m)' /><path d='M4 21h11v6H4zM17 21h11v6H17z' fill='#c9a34f' /></>,
    rocket: <><path d='M16 1.500 21 8v14H11V8z' fill='var(--m)' /><path d='M16 1.500 21 8H11z' fill='var(--l)' /><path d='M11 18v8.500l-4.500 3V23zM21 18v8.500l4.500 3V23zM13.500 22h5v5.500h-5z' fill='var(--d)' /></>,
    blade: turned(<><path d='M16 1.500 20 6.500v14.700a1 1 0 0 1-1 1h-6a1 1 0 0 1-1-1V6.500z' fill='var(--m)' /><path d='M16 1.500 20 6.500v14.700a1 1 0 0 1-1 1h-3z' fill='var(--d)' /><rect x='13.700' y='23.600' width='4.600' height='7' rx='1.800' fill='var(--w)' /></>),
    spear: turned(<><rect x='14.700' y='10' width='2.600' height='21' rx='1.300' fill='var(--w)' /><path d='M16 .5 20 7l-2.500 5h-3L12 7z' fill='var(--m)' /></>),
    club: turned(<>{handle}<rect x='10.500' y='1.500' width='11' height='15' rx='4.500' fill='var(--m)' /><path d='M10.500 6h11v2.600h-11zM10.500 11h11v2.600h-11z' fill='var(--d)' /></>),
    axe: turned(<>{handle}<path d='M12.800 4.500c0-1 .8-1.800 1.800-1.800H18c6 0 9.500 4.200 9.500 11-3-2.200-6-2.700-9.500-1.700h-3.400c-1 0-1.800-.8-1.800-1.800z' fill='var(--m)' /></>),
    pickaxe: turned(<>{handle}<path d='M2.500 12.500C6.500 5 11 2.500 16 2.500S25.500 5 29.500 12.500C24.500 9.300 20.500 8.300 16 8.300S7.500 9.300 2.500 12.500z' fill='var(--m)' /></>),
    hammer: turned(<>{handle}<path d='M7 4h15a3 3 0 0 1 3 3v3.500H7z' fill='var(--m)' /><path d='M7 4h4v6.500H7z' fill='var(--d)' /></>),
    saw: <><path d='M12 11h16.500a2.500 2.500 0 0 1 0 7H12z' fill='#c4c9d1' /><path d='M12 18h16l-1.500 2.200L25 18l-1.500 2.200L22 18l-1.500 2.200L19 18l-1.500 2.200L16 18l-1.500 2.200z' fill='#8d939e' /><rect x='2.500' y='9' width='11' height='12' rx='2.500' fill='var(--m)' /><path d='M4.500 9V6h7v3' fill='none' stroke='var(--d)' strokeWidth='2.200' /></>,
    bomb: <><path d='M20 9c1-4 4-5.500 7.500-5' fill='none' stroke='var(--w)' strokeWidth='2.200' strokeLinecap='round' /><circle cx='14.500' cy='18.500' r='10.500' fill='var(--m)' /><path d='M8.500 16a6.500 6.500 0 0 1 4.500-4' fill='none' stroke='var(--l)' strokeWidth='2.400' strokeLinecap='round' /></>,
    charge: <><rect x='4' y='8' width='24' height='17' rx='2.500' fill='var(--m)' /><path d='M4 14h24v4H4z' fill='var(--d)' /><rect x='11' y='11' width='10' height='10' rx='1.500' fill='#2c2f36' /><path d='M13.500 14h5v2.400h-5z' fill='#d9583f' /></>,
    helmet: <><path d='M5 17C5 9 9.500 4.500 16 4.500S27 9 27 17v7.500c0 1-.7 1.700-1.700 1.700h-3.100c-1 0-1.700-.7-1.700-1.700V19h-9v5.500c0 1-.7 1.700-1.700 1.700H6.700c-1 0-1.700-.7-1.700-1.700z' fill='var(--m)' /><path d='M5 14.500h22v2.800H5z' fill='var(--d)' /></>,
    vest: <><path d='M10.500 4c1 3 3 4.300 5.500 4.300S20.500 7 21.500 4L27 7v6l-2.500 2v11c0 1-.8 1.800-1.800 1.800H9.300c-1 0-1.800-.8-1.800-1.800V15L5 13V7z' fill='var(--m)' /><path d='M10.500 13.500h11v8h-11z' fill='var(--d)' /></>,
    shirt: <><path d='M11 4c1 2.500 2.800 3.500 5 3.500S20 6.500 21 4l8 4.500-2.500 6.500-3.500-1.300V27c0 .6-.4 1-1 1H10c-.6 0-1-.4-1-1V13.700L5.500 15 3 8.500z' fill='var(--m)' /><path d='M11 4c1 2.500 2.800 3.500 5 3.500S20 6.500 21 4l2 1.100c-1.200 3.400-3.700 5-7 5s-5.800-1.600-7-5z' fill='var(--d)' /></>,
    trousers: <><path d='M9 3.500h14c.9 0 1.600.6 1.700 1.500L26.600 27c.1 1-.7 1.900-1.700 1.900h-4.100c-.9 0-1.500-.6-1.700-1.400L16 14l-3.100 13.500c-.2.8-.8 1.400-1.700 1.400H7.100c-1 0-1.800-.9-1.700-1.900L7.300 5c.1-.9.8-1.500 1.700-1.500z' fill='var(--m)' /><path d='M7.300 5c.1-.9.8-1.500 1.700-1.500h14c.9 0 1.600.6 1.700 1.500l.2 3H7.100z' fill='var(--d)' /></>,
    boots: <><path d='M6.500 6h6c.8 0 1.500.7 1.500 1.500v17c0 .8-.7 1.500-1.500 1.500H4c-.8 0-1.500-.7-1.500-1.500v-1.700c0-3 2.500-3.300 2.500-6V7.500C5 6.700 5.700 6 6.500 6zM25.500 6h-6c-.8 0-1.500.7-1.500 1.500v17c0 .8.7 1.500 1.500 1.500H28c.8 0 1.500-.7 1.500-1.500v-1.700c0-3-2.500-3.300-2.500-6V7.500C27 6.700 26.300 6 25.500 6z' fill='var(--m)' /><path d='M5 10.500h9V13H5zM18 10.500h9V13h-9z' fill='var(--d)' /></>,
    gloves: <><path d='M9 13V6.500a2 2 0 0 1 4 0V4.800a2 2 0 0 1 4 0v1.700a2 2 0 0 1 4 0V16l2.400-2.600a2 2 0 0 1 3 2.700L21 24H9z' fill='var(--m)' /><rect x='8.500' y='23' width='13' height='5.500' rx='1.500' fill='var(--d)' /></>,
    pack: <><path d='M12 7V5.500A2.500 2.500 0 0 1 14.500 3h3A2.500 2.500 0 0 1 20 5.500V7' fill='none' stroke='var(--d)' strokeWidth='2.200' /><path d='M7 13c0-4 3.500-7 9-7s9 3 9 7v13.500c0 1-.8 1.800-1.800 1.800H8.800c-1 0-1.800-.8-1.800-1.800z' fill='var(--m)' /><rect x='10' y='17' width='12' height='8' rx='1.500' fill='var(--d)' /><path d='M10 12.500h12' stroke='var(--l)' strokeWidth='1.800' strokeLinecap='round' /></>,
    bandage: <><path d='M7 9.500 22 4l5.500 4.500v12L12 27 5 22z' fill='var(--m)' /><path d='M5 14.500 12 18l15.500-6.300M12 18v9' fill='none' stroke='var(--d)' strokeWidth='1.800' /></>,
    syringe: turned(<><path d='M15.300 1h1.400v7h-1.400z' fill='#9aa1ad' /><rect x='11.500' y='8' width='9' height='15' rx='1.500' fill='#d7dde4' /><path d='M11.500 14h9v7.500c0 .8-.7 1.500-1.500 1.500h-6c-.8 0-1.500-.7-1.500-1.500z' fill='var(--m)' /><path d='M15 23h2v5h-2zM11.500 27.500h9V30h-9z' fill='#9aa1ad' /></>),
    kit: <><path d='M11.500 8V6a2 2 0 0 1 2-2h5a2 2 0 0 1 2 2v2' fill='none' stroke='var(--d)' strokeWidth='2.200' /><rect x='3.500' y='8' width='25' height='19' rx='2.500' fill='var(--m)' /><path d='M16 23.500s-5-3-5-6.300a2.700 2.700 0 0 1 5-1.400 2.700 2.700 0 0 1 5 1.400c0 3.300-5 6.300-5 6.300z' fill='#f2eee6' /></>,
    pills: <><rect x='9.500' y='3' width='13' height='5' rx='1.500' fill='#e6e3dc' /><path d='M8 9h16v17.500c0 1-.8 1.800-1.800 1.800H9.800c-1 0-1.800-.8-1.800-1.800z' fill='var(--m)' /><path d='M8 14.500h16v7H8z' fill='#f2eee6' /></>,
    meat: <><path d='M5 12c1-5 7-7.500 12.500-5.500S28 13 26.500 18s-6 7-11 6.500S4 17.500 5 12z' fill='var(--m)' /><path d='M9 12.500c1.500-3 5-4 8-3' fill='none' stroke='var(--l)' strokeWidth='2.400' strokeLinecap='round' /><circle cx='19.500' cy='16.500' r='2.600' fill='#f0e6dc' /></>,
    fish: <><path d='M3 16c4-6 13-8.500 19-3l6-4.500v15L22 19c-6 5.500-15 3-19-3z' fill='var(--m)' /><circle cx='9' cy='14.500' r='1.500' fill='#26282e' /><path d='M14 11c2.500 3 2.500 7 0 10' fill='none' stroke='var(--d)' strokeWidth='1.800' /></>,
    plant: <><path d='M16 29V14' stroke='var(--d)' strokeWidth='2.400' strokeLinecap='round' /><path d='M16 17C8 17 5 12 5 6c7 0 11 4 11 11zM16 21c7 0 10.500-4 11-10-7 0-11 4-11 10z' fill='var(--m)' /></>,
    fruit: <><path d='M16 9c-1-3 0-5 3-6' fill='none' stroke='var(--w)' strokeWidth='2.200' strokeLinecap='round' /><path d='M16 9c4-3 11-1 11 7 0 7-5 12-11 12S5 23 5 16c0-8 7-10 11-7z' fill='var(--m)' /><path d='M9 15c.3-2 1.500-3.200 3.300-3.500' fill='none' stroke='var(--l)' strokeWidth='2.200' strokeLinecap='round' /></>,
    can: <><path d='M7 7h18v18c0 2-4 3.500-9 3.500S7 27 7 25z' fill='var(--m)' /><ellipse cx='16' cy='7' rx='9' ry='3' fill='#c9ced6' /><path d='M7 13c4 2 14 2 18 0v7c-4 2-14 2-18 0z' fill='#f2eee6' /></>,
    bottle: <><rect x='12.500' y='2.500' width='7' height='4' rx='1.200' fill='var(--w)' /><path d='M13 7h6v3.500c3 1.200 4.500 3.500 4.500 6.500v10c0 1-.8 1.800-1.800 1.800H10.300c-1 0-1.800-.8-1.800-1.800V17c0-3 1.500-5.300 4.500-6.500z' fill='#c9d6df' /><path d='M8.500 17.500h15V27c0 1-.8 1.800-1.800 1.800H10.300c-1 0-1.800-.8-1.800-1.800z' fill='var(--m)' /></>,
    log: <><path d='M8 9h17v14H8z' fill='var(--m)' /><ellipse cx='25' cy='16' rx='3.500' ry='7' fill='var(--d)' /><ellipse cx='8' cy='16' rx='3.500' ry='7' fill='var(--l)' /><ellipse cx='8' cy='16' rx='1.500' ry='3.400' fill='none' stroke='var(--m)' strokeWidth='1.400' /></>,
    stone: <><path d='M4 20 9 9.500 18 6l9.500 7.500L28 23l-6.500 4H9z' fill='var(--m)' /><path d='M9 9.500 18 6l9.500 7.500L18 15z' fill='var(--l)' /><path d='M18 15l9.500-1.500L28 23l-6.500 4z' fill='var(--d)' /></>,
    bar: <><path d='M10 9h12l4.500 14h-21z' fill='var(--m)' /><path d='M10 9h12l1.300 4H8.700z' fill='var(--l)' /><path d='M22 9l4.500 14h-5z' fill='var(--d)' /></>,
    dust: <><path d='M3 25c2-6 7-13 13-13s11 7 13 13c-5 3-21 3-26 0z' fill='var(--m)' /><path d='M10 18c1.500-2.500 3.500-4 6-4' fill='none' stroke='var(--l)' strokeWidth='2.200' strokeLinecap='round' /><circle cx='8' cy='11' r='1.400' fill='var(--d)' /><circle cx='23' cy='9.500' r='1.400' fill='var(--d)' /></>,
    cloth: <><path d='M5 8c4-3 8 1 11 0s7-3 11 0v16c-4-3-8 1-11 0s-7 3-11 0z' fill='var(--m)' /><path d='M5 14c4-3 8 1 11 0s7-3 11 0v3.500c-4-3-8 1-11 0s-7 3-11 0z' fill='var(--d)' /></>,
    drop: <><path d='M16 2.500c6 7.500 9 12 9 16.500a9 9 0 1 1-18 0c0-4.500 3-9 9-16.500z' fill='var(--m)' /><path d='M11 19c0 3 1.800 5 4.500 5.500' fill='none' stroke='var(--l)' strokeWidth='2.200' strokeLinecap='round' /></>,
    gear: <><path d='M14 3h4l.8 3.600 2.500 1 3.100-2 2.800 2.800-2 3.100 1 2.500L29.500 15v4l-3.500.800-1 2.500 2 3.100-2.800 2.800-3.100-2-2.500 1L18 30.500h-4l-.8-3.300-2.500-1-3.100 2-2.800-2.800 2-3.100-1-2.500L2.500 19v-4l3.300-.8 1-2.500-2-3.100 2.800-2.800 3.100 2 2.500-1z' transform='translate(1.300 1.300) scale(.92)' fill='var(--m)' /><circle cx='16' cy='16.500' r='4.500' fill='var(--card)' /></>,
    pipe: <><path d='M4 9h15a5 5 0 0 1 5 5v14h-7V16H4z' fill='var(--m)' /><path d='M3 7.500h4v10H3zM15.500 25.500h10v3.800h-10z' fill='var(--d)' /></>,
    spring: <path d='M8 26c10 0 16-2 16-4s-16-2-16-4.500S24 15 24 12.500 8 10.500 8 8s6-3.500 16-3.500' fill='none' stroke='var(--m)' strokeWidth='3' strokeLinecap='round' />,
    wire: <><path d='M6 26V16c0-6 4-9 10-9s10 3 10 9v10' fill='none' stroke='var(--m)' strokeWidth='3' strokeLinecap='round' /><path d='M3.500 23h5v6h-5zM23.500 23h5v6h-5z' fill='var(--d)' /></>,
    board: <><rect x='4' y='6' width='24' height='20' rx='2' fill='var(--m)' /><rect x='11' y='11' width='10' height='10' rx='1' fill='#2c2f36' /><path d='M4 11h4M4 16h4M4 21h4M24 11h4M24 16h4M24 21h4' stroke='#d8b45a' strokeWidth='1.800' /></>,
    lamp: <><path d='M16 3a9 9 0 0 1 5 16.500V22H11v-2.500A9 9 0 0 1 16 3z' fill='var(--m)' /><path d='M11.500 23.500h9V26h-9zM13 27h6v2.500h-6z' fill='#9aa1ad' /></>,
    box: <><path d='M3.500 10h25v16.500H3.500z' fill='var(--m)' /><path d='M5.500 5h21l2 5h-25z' fill='var(--l)' /><path d='M13 10h6v6h-6z' fill='var(--d)' /></>,
    door: <><path d='M7 3h18v26H7z' fill='var(--d)' /><path d='M9.500 5.500h13V29h-13z' fill='var(--m)' /><circle cx='19.500' cy='17.500' r='1.700' fill='#e3c063' /></>,
    lock: <><path d='M10 14v-4a6 6 0 0 1 12 0v4' fill='none' stroke='#9aa1ad' strokeWidth='3' /><rect x='6' y='14' width='20' height='15' rx='2.500' fill='var(--m)' /><path d='M14.800 19.500h2.400v5h-2.400z' fill='var(--card)' /></>,
    wall: <><path d='M3 6h26v20H3z' fill='var(--d)' /><path d='M4 7h11v5.500H4zM16.500 7H28v5.500H16.500zM4 14h6v5H4zM11.500 14h10v5h-10zM23 14h5v5h-5zM4 20.500h11V25H4zM16.500 20.500H28V25H16.500z' fill='var(--m)' /></>,
    bed: <><path d='M3 12h26v12H3z' fill='var(--m)' /><path d='M3 7h3.500v21H3zM25.500 15H29v13h-3.500z' fill='var(--w)' /><rect x='7.500' y='12' width='7' height='5.500' rx='1.500' fill='#f2eee6' /></>,
    furnace: <><path d='M6 28V13c0-5.500 4-9.500 10-9.500S26 7.500 26 13v15z' fill='var(--m)' /><path d='M10.500 28v-7c0-3 2.200-5 5.500-5s5.500 2 5.500 5v7z' fill='#2c2f36' /><path d='M16 18.500c2.500 2.500 3 4 3 5.500a3 3 0 0 1-6 0c0-1.500.5-3 3-5.500z' fill='#ee8d3a' /></>,
    trap: <><path d='M3 21C5 13 10 9 16 9s11 4 13 12z' fill='none' stroke='var(--m)' strokeWidth='3' /><path d='M5 20l2.500-5 2 5 2.500-6 2 6 2-6.500 2 6.500 2-6 2.500 6 2-5 2.500 5z' fill='var(--d)' /><rect x='3' y='21' width='26' height='4.500' rx='1.500' fill='var(--m)' /></>,
    turret: <><path d='M8 6h12v9H8z' fill='var(--m)' /><path d='M20 8.500h9v3.500h-9z' fill='var(--d)' /><path d='M12.500 15h3.500v5h-3.500z' fill='var(--d)' /><path d='M14 19 6 29h3.500l4.700-5.500L19 29h3.500z' fill='var(--w)' /></>,
    card: <><rect x='3' y='7' width='26' height='18' rx='2.500' fill='var(--m)' /><path d='M3 11h26v4H3z' fill='var(--d)' /><path d='M7 19h9v2.500H7z' fill='#f2eee6' /></>,
    paper: <><path d='M7 3h13l6 6v20H7z' fill='var(--m)' /><path d='M20 3l6 6h-6z' fill='var(--d)' /><path d='M11 14h11M11 18.500h11M11 23h7' stroke='var(--d)' strokeWidth='1.800' strokeLinecap='round' /></>,
    plan: <><path d='M4 5h24v22H4z' fill='#3d7fc0' /><path d='M9 21V12l7-4 7 4v9z' fill='none' stroke='#dcebf8' strokeWidth='1.800' /><path d='M13.500 21v-5h5v5' fill='none' stroke='#dcebf8' strokeWidth='1.800' /></>,
    present: <><path d='M4 13h24v15H4z' fill='var(--m)' /><path d='M3 8.500h26V14H3z' fill='var(--l)' /><path d='M14 8.500h4V28h-4z' fill='#f0d36a' /><path d='M16 8.500C10 9 8 3 12 3s4 5.500 4 5.500 0-5.500 4-5.500 2 6-4 5.500z' fill='none' stroke='#f0d36a' strokeWidth='2' /></>,
    wheel: <><circle cx='16' cy='16' r='13' fill='var(--d)' /><circle cx='16' cy='16' r='7.500' fill='var(--m)' /><circle cx='16' cy='16' r='2.500' fill='var(--d)' /></>,
    engine: <><path d='M8 10h15v14H8z' fill='var(--m)' /><path d='M11 5h9v5h-9zM4 13h4v8H4zM23 13h5v7h-5z' fill='var(--d)' /><path d='M12 13.500v7M15.500 13.500v7M19 13.500v7' stroke='var(--l)' strokeWidth='1.600' /></>,
    boat: <><path d='M3 18h26l-4 8H8z' fill='var(--m)' /><path d='M15 4v13M15 5l9 10H15z' stroke='var(--w)' strokeWidth='1.600' fill='#f0ece2' /></>,
    note: <><path d='M12 6.500 26 3.500v17' fill='none' stroke='var(--m)' strokeWidth='2.800' /><path d='M12 6.500v17' stroke='var(--m)' strokeWidth='2.800' /><ellipse cx='9' cy='24' rx='4.500' ry='3.500' fill='var(--m)' /><ellipse cx='23' cy='21' rx='4.500' ry='3.500' fill='var(--d)' /></>,
    skull: <><path d='M16 3C9 3 4.500 7.500 4.500 14c0 4 1.700 6.500 4 8v5.500h15V22c2.300-1.500 4-4 4-8C27.500 7.500 23 3 16 3z' fill='var(--m)' /><circle cx='11.500' cy='14.500' r='3' fill='#2c2f36' /><circle cx='20.500' cy='14.500' r='3' fill='#2c2f36' /><path d='M13 23.500v4M16 23.500v4M19 23.500v4' stroke='var(--d)' strokeWidth='1.500' /></>,
    radio: <><path d='M21 4v7' stroke='#9aa1ad' strokeWidth='2.200' strokeLinecap='round' /><rect x='8' y='10' width='16' height='19' rx='2.500' fill='var(--m)' /><rect x='11' y='13' width='10' height='5' rx='1' fill='#cfe3c4' /><path d='M11.500 21.500h9M11.500 25h9' stroke='var(--d)' strokeWidth='1.800' strokeLinecap='round' /></>,
    eye: <><circle cx='10' cy='19' r='6.500' fill='var(--m)' /><circle cx='22' cy='19' r='6.500' fill='var(--m)' /><path d='M6 14l3-8h4l2 9M26 14l-3-8h-4l-2 9' fill='var(--d)' /><circle cx='10' cy='19' r='3.500' fill='#a9cbe0' /><circle cx='22' cy='19' r='3.500' fill='#a9cbe0' /></>,
    thing: <><path d='M15 3.600a2 2 0 0 1 2 0l9.900 5.300-10.900 6-10.900-6z' fill='var(--l)' /><path d='M4 10.600 15.200 16.700v12.600L5 23.800a2 2 0 0 1-1-1.700z' fill='var(--m)' /><path d='M28 10.600 16.800 16.700v12.600L27 23.800a2 2 0 0 0 1-1.700z' fill='var(--d)' /></>,
} satisfies Record<string, ReactNode>;
export type Sign = keyof typeof signs;

/** The first that fits says what it is and in which colour. Short names of the game, as its console uses them. */
const kinds: [RegExp, Sign, string][] = [
    [/^blueprint/, 'plan', '#3d7fc0'],
    [/^ammo\.(rocket|grenade)|^submarine\.torpedo/, 'rocket', '#8a9a5b'],
    [/^ammo\.(shotgun|handmade)/, 'shells', '#b8442f'],
    [/^ammo\.pistol/, 'rounds', '#c99b45'],
    [/^ammo/, 'rounds', '#b8863b'],
    [/^arrow/, 'arrow', '#9aa1ad'],
    [/^(rocket\.launcher|multiplegrenadelauncher|homingmissile|minigun|flamethrower|military flamethrower)/, 'launcher', '#68744c'],
    [/^(pistol|revolver|nailgun|flaregun)/, 'pistol', '#7e8590'],
    [/^(shotgun|blunderbuss)/, 'shotgun', '#7e8590'],
    [/^(rifle|smg|lmg|hmlmg|gun|t1_smg|snowballgun|speargun)/, 'rifle', '#6d747f'],
    [/^(bow|crossbow|compound|minicrossbow|legacy ?bow)/, 'bow', '#9a6b3f'],
    [/^explosive\.timed|^explosive\.satchel/, 'charge', '#a9854f'],
    [/^(grenade|explosives?$|supply\.signal|flare|firework|ammo\.catapult|catapult|snowball$|lunarnewyear|surveycharge|grenade)/, 'bomb', '#5d6b4a'],
    [/^(spear|pitchfork|salvaged\.cleaver\.spear)/, 'spear', '#9aa1ad'],
    [/^(knife|bone\.knife|salvaged\.sword|longsword|machete|sickle|candycaneclub|salvaged\.cleaver|paddle|vampire|krieg|cutlass|mace\.blade)/, 'blade', '#b3bac5'],
    [/^(mace|bone\.club|torch|baton|cakefiveyear|rock$|boomerang|skull_?club)/, 'club', '#8f7a62'],
    [/^(chainsaw|jackhammer)/, 'saw', '#d2763a'],
    [/(axe|hatchet|concretehatchet)/, 'axe', '#9aa4b2'],
    [/pick/, 'pickaxe', '#9aa4b2'],
    [/^(hammer|toolgun|wiretool|hosetool|pipetool|building\.planner|salvaged\.hammer)/, 'hammer', '#8f99a8'],
    [/(backpack|parachute)/, 'pack', '#7a7a4e'],
    [/^(largemedkit|medkit)/, 'kit', '#c24a3d'],
    [/^(syringe)/, 'syringe', '#c24a3d'],
    [/^bandage/, 'bandage', '#e4ddcf'],
    [/^(antiradpills|maxhealthtea|.*tea(\.|$)|pie)/, 'pills', '#4f9c86'],
    [/helmet|facemask|^hat|\.hat|^mask|^bucket\.helmet|coffeecan|riot|^deer\.skull|bandana|balaclava|beenie|boonie|cap$|headwrap|^head/, 'helmet', '#8c7a5e'],
    [/plate\.torso|jacket|vest|metal\.plate|hazmat|roadsign\.jacket|suit|ninja|scientist|chestplate|poncho|^attire\.hide\.poncho/, 'vest', '#7d8794'],
    [/pants|kilt|skirt|shorts|trousers|leggings/, 'trousers', '#5f6e86'],
    [/shoes|boots|flippers/, 'boots', '#77583d'],
    [/gloves/, 'gloves', '#8a6a48'],
    [/shirt|hoodie|tshirt|tactical|halterneck|^attire|vestment|dress|burlap/, 'shirt', '#8d8168'],
    [/fish|shark|anchovy|sardine|herring|trout|perch|catfish|salmon|minnow/, 'fish', '#6f9db5'],
    [/(meat|chicken|bear|wolf|pork|deer|horse|human|boar|bacon|jerky|crocodile|tiger|panther|snake|grub|worm).*|\.burned|\.cooked|\.raw/, 'meat', '#b1573f'],
    [/^(water|waterjug|smallwaterbottle|botabag|bottle|fluid|milk|jar\.)/, 'bottle', '#4f8fc7'],
    [/^(can\.|granolabar|chocolate|candycane|jar|black\.raspberries|bread|bun|honey)/, 'can', '#b9793f'],
    [/^(seed|clone|sapling|plantfiber|corn|wheat|cactus|flower|sunflower|orchid|rose)/, 'plant', '#5fa04e'],
    [/^(apple|pumpkin|potato|mushroom|.*berry|.*berries|egg)/, 'fruit', '#c65a3c'],
    [/^wood$|^log|^charcoal|horsedung|^woodcross/, 'log', '#9a6b3f'],
    [/^stones?$|\.ore$|^rock|^diesel_barrel|ore$/, 'stone', '#8d8f93'],
    [/^(metal\.fragments|metal\.refined|metalblade|sheetmetal|hq\.|roadsigns|propanetank|metal)/, 'bar', '#a7b0bb'],
    [/^(sulfur|gunpowder|fertilizer|ducttape$|bone\.fragments|sand|clay|fat\.animal|horsemeat)/, 'dust', '#d1b04a'],
    [/^(cloth|leather|sewingkit|tarp|rope|ptz|rug|curtain)/, 'cloth', '#b49a74'],
    [/^(lowgradefuel|crude\.oil|diesel|napalm|fuel)/, 'drop', '#c0502f'],
    [/^(gears|cog)/, 'gear', '#8f98a5'],
    [/^(metalpipe|pipe|fluid\.)/, 'pipe', '#848d9a'],
    [/^metalspring/, 'spring', '#9aa4b2'],
    [/^(techparts|targeting|cctv|computer|rf|smart|electric\.(?!door)|ledlight|storage\.monitor|industrial|elevator|power|generator|solar|battery|wind)/, 'board', '#4f8a66'],
    [/^(wire|cable|hose|xmas\.lights)/, 'wire', '#c3a13f'],
    [/(light|lamp|lantern|candle|torch|jackolantern|sign\.neon|discoball|strobe|spotlight|searchlight)/, 'lamp', '#e2b84a'],
    [/^(keycard|vending|photo|cash|scrap\.card|gift\.card|idtag|vehicle\.key)/, 'card', '#3f8fb8'],
    [/^(lock|door\.key)/, 'lock', '#a8863f'],
    [/^(door|shutter|gates|floor\.grill|floor\.ladder|floor\.triangle|window|wall\.window)/, 'door', '#93704a'],
    [/^(wall|barricade|building|gate|watchtower|ladder|embrasure|mailbox\.wall|graveyard|cupboard\.frame)/, 'wall', '#8c8478'],
    [/^(bed|sleepingbag|beachtowel|sofa|chair|rug|hammock|armoire)/, 'bed', '#a35b46'],
    [/^(furnace|bbq|campfire|fireplace|stove|cauldron|mixingtable|small\.oil|oven|cookingworkbench|skull_fire)/, 'furnace', '#7d7972'],
    [/^(trap|spikes|landmine|guntrap|flameturret|beartrap)/, 'trap', '#8d939e'],
    [/^(autoturret|samsite|turret|hobobarrel|mlrs|ballista)/, 'turret', '#7b8468'],
    [/^(box|stash|fridge|locker|cupboard|workbench|dropbox|coffin|vending|composter|planter|research|repair|table|shelves|crate|barrel|storage|mailbox|chest|tool)/, 'box', '#98774c'],
    [/^(map|note|paper|book|sign|painting|poster|photoframe|spraycan|.*frame)/, 'paper', '#e0d6bf'],
    [/^(xmas|easter|halloween|stocking|snowman|gingerbread|santa|pookie|present|wrap|lunar|door\.garland|candy)/, 'present', '#bd4438'],
    [/(guitar|drum|tuba|trumpet|piano|xylophone|flute|tambourine|cassette|boombox|jingle|fun\.)/, 'note', '#a9713e'],
    [/^(horse|saddle|wheel|tyre|vehicle\.|modularcar)/, 'wheel', '#737a86'],
    [/^(carburetor|crankshaft|piston|sparkplug|valve|engine)/, 'engine', '#7d8794'],
    [/^(boat|kayak|tugboat|rowboat|diving\.|submarine)/, 'boat', '#5f8fa8'],
    [/^(skull|bone|wolfmeat\.spoiled|head\.)/, 'skull', '#e3dccb'],
    [/^(radio|walkie|pager|mobilephone|telephone)/, 'radio', '#6b7280'],
    [/^(binocular|nightvision|weapon\.mod|scope|glasses)/, 'eye', '#5d6674'],
    [/^scrap/, 'gear', '#b07b4c'],
];
/** For a name nobody knew when this was written, by the category the game puts it in. */
const groups: Record<number, [Sign, string]> = { 0: ['rifle', '#6d747f'], 1: ['wall', '#8c8478'], 2: ['box', '#98774c'], 3: ['stone', '#8d8f93'], 4: ['shirt', '#8d8168'], 5: ['hammer', '#8f99a8'], 6: ['bandage', '#e4ddcf'], 7: ['meat', '#b1573f'], 8: ['rounds', '#b8863b'], 9: ['trap', '#8d939e'], 13: ['gear', '#8f98a5'], 16: ['board', '#4f8a66'], 17: ['note', '#a9713e'] };

export function signOf(short: string, group?: number | null): { sign: Sign; color: string } {
    const found = kinds.find(([name]) => name.test(short));
    if (found) return { sign: found[1], color: found[2] };
    const [sign, color] = (group != null && groups[group]) || (['thing', '#8f8a80'] as const);
    return { sign, color };
}

export function Thing({ short, group }: { short: string; group?: number | null }) {
    const { sign, color } = signOf(short, group);
    return (
        <svg viewBox='0 0 32 32' className='rustt-thing' aria-hidden style={{ '--m': color } as React.CSSProperties}>
            {signs[sign]}
        </svg>
    );
}
