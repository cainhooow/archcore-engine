/* Nome do contêiner do laboratório sem valor fixo: LAB_NAME > LAB_NAME do arquivo de ambiente > padrão. */
const fs=require('fs'),path=require('path');
const file=process.env.LAB_ENV_FILE||path.resolve(__dirname,'../../.codex-work/cro-claude/archpanel2/lab/.env');
let fromFile='';try{fromFile=(fs.readFileSync(file,'utf8').match(/^LAB_NAME=(.+)$/m)||[])[1]||''}catch(e){}
module.exports=process.env.LAB_NAME||fromFile||'mm-ap2';
