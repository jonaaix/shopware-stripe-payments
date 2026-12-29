function n(t,o,c){const e=URL.createObjectURL(new Blob([o],{type:c}));Object.assign(document.createElement("a"),{href:e,download:t}).click(),setTimeout(()=>URL.revokeObjectURL(e),1e3)}export{n as d};
