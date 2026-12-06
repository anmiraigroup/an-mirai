'use strict';
(()=>{
 const root=document.documentElement;
 const dateFormat=root.dataset.dateFormat||'Y-n-j';
 const datetimeFormat=root.dataset.datetimeFormat||'Y-n-j H:i:s';
 const pad=value=>String(value).padStart(2,'0');
 const format=(pattern,parts)=>[...pattern].map(token=>{
  switch(token){
   case 'Y':return String(parts.year);
   case 'y':return String(parts.year).slice(-2);
   case 'm':return pad(parts.month);
   case 'n':return String(parts.month);
   case 'd':return pad(parts.day);
   case 'j':return String(parts.day);
   case 'H':return pad(parts.hour);
   case 'G':return String(parts.hour);
   case 'h':return pad((parts.hour%12)||12);
   case 'g':return String((parts.hour%12)||12);
   case 'i':return pad(parts.minute);
   case 's':return pad(parts.second);
   case 'A':return parts.hour<12?'AM':'PM';
   case 'a':return parts.hour<12?'am':'pm';
   default:return token;
  }
 }).join('');
 const datePattern=/(^|[^\d])(\d{4})([-/.年])(\d{1,2})([-/.月])(\d{1,2})日?(?:[ T]+(\d{1,2}):(\d{2})(?::(\d{2}))?)?(?!\d)/g;
 const ignored=new Set(['SCRIPT','STYLE','TEXTAREA','INPUT','SELECT','OPTION','PRE','CODE']);
 const formatNode=node=>{
  if(node.nodeType!==Node.TEXT_NODE||ignored.has(node.parentElement?.tagName))return;
  const original=node.nodeValue||'';
  datePattern.lastIndex=0;
  const formatted=original.replace(datePattern,(match,prefix,year,sep1,month,sep2,day,hour,minute,second)=>{
   const y=Number(year),m=Number(month),d=Number(day),hasTime=hour!==undefined;
   if(!Number.isInteger(y)||m<1||m>12||d<1||d>new Date(y,m,0).getDate())return match;
   const h=hasTime?Number(hour):0,mi=hasTime?Number(minute):0,s=hasTime?Number(second||0):0;
   if(hasTime&&(h>23||mi>59||s>59))return match;
   return prefix+format(hasTime?datetimeFormat:dateFormat,{year:y,month:m,day:d,hour:h,minute:mi,second:s});
  });
  if(formatted!==original)node.nodeValue=formatted;
 };
 const walk=node=>{if(node.nodeType===Node.TEXT_NODE){formatNode(node);return;}if(node.nodeType!==Node.ELEMENT_NODE||ignored.has(node.tagName))return;const walker=document.createTreeWalker(node,NodeFilter.SHOW_TEXT);while(walker.nextNode())formatNode(walker.currentNode);};
 walk(document.body);
 new MutationObserver(records=>records.forEach(record=>record.addedNodes.forEach(walk))).observe(document.body,{childList:true,subtree:true});
})();
